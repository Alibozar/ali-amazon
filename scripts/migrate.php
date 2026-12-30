<?php
declare(strict_types=1);

/**
 * ALIBOZAR Phase 47 migration manager.
 * Commands: php scripts/migrate.php plan|status|apply [service]
 *
 * MySQL DDL implicitly commits. A failed migration is intentionally blocked
 * until an operator inspects and repairs the partially-applied schema.
 */
$root = dirname(__DIR__);
$manifestFile = $root . '/database/migrations/manifest.json';
$manifest = json_decode((string)file_get_contents($manifestFile), true, 512, JSON_THROW_ON_ERROR);
$command = $argv[1] ?? 'plan';
$filter = $argv[2] ?? null;
if (!in_array($command, ['plan','status','apply'], true)) {
    fwrite(STDERR, "Usage: php scripts/migrate.php plan|status|apply [service]\n"); exit(2);
}
$groups = [];
foreach ($manifest['migrations'] as $m) {
    if ($filter !== null && $m['service'] !== $filter) continue;
    $groups[$m['service']][] = $m;
}
if (!$groups) { fwrite(STDERR, "No migrations matched.\n"); exit(2); }

function connectDb(array $m): PDO {
    $p = $m['env_prefix'];
    $host = getenv($p.'_DB_HOST') ?: '127.0.0.1';
    $port = getenv($p.'_DB_PORT') ?: '3306';
    $name = getenv($p.'_DB_NAME') ?: ('alibozar_' . $m['service']);
    $user = getenv($p.'_DB_USER') ?: 'root';
    $pass = getenv($p.'_DB_PASSWORD') ?: '';
    return new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}
function statements(string $sql): array {
    $sql = preg_replace('/^\s*USE\s+[`a-zA-Z0-9_]+\s*;\s*$/mi', '', $sql);
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    $parts = preg_split('/;\s*(?:\r?\n|$)/', (string)$sql);
    return array_values(array_filter(array_map('trim', $parts), static fn($v) => $v !== ''));
}
foreach ($groups as $service => $items) {
    echo "\n[{$service}]\n";
    if ($command === 'plan') {
        foreach ($items as $m) echo "PLAN {$m['version']}  {$m['file']}\n";
        continue;
    }
    $first = $items[0];
    $pdo = connectDb($first);
    $pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
      version VARCHAR(190) NOT NULL PRIMARY KEY,
      migration_file VARCHAR(500) NOT NULL,
      checksum CHAR(64) NOT NULL,
      status ENUM('started','applied','failed') NOT NULL,
      started_at DATETIME(6) NOT NULL,
      applied_at DATETIME(6) NULL,
      error_text VARCHAR(2000) NULL
    ) ENGINE=InnoDB");
    $lockName = 'alibozar:migrate:' . $service;
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 10)'); $lock->execute([$lockName]);
    if ((int)$lock->fetchColumn() !== 1) throw new RuntimeException("Could not acquire migration lock for {$service}");
    try {
        foreach ($items as $m) {
            $path = $root . '/' . $m['file'];
            if (!is_file($path)) throw new RuntimeException("Missing migration file: {$m['file']}");
            $sql = (string)file_get_contents($path);
            $checksum = hash('sha256', $sql);
            $q = $pdo->prepare('SELECT checksum,status FROM schema_migrations WHERE version=?');
            $q->execute([$m['version']]); $existing = $q->fetch();
            if ($existing) {
                if (!hash_equals($existing['checksum'], $checksum)) throw new RuntimeException("Checksum drift: {$service}/{$m['version']}");
                if ($existing['status'] === 'applied') { echo "APPLIED {$m['version']}\n"; continue; }
                throw new RuntimeException("Migration {$m['version']} is {$existing['status']}; manual inspection required.");
            }
            if ($command === 'status') { echo "PENDING {$m['version']}\n"; continue; }
            echo "APPLY {$m['version']} ... ";
            $ins = $pdo->prepare("INSERT INTO schema_migrations(version,migration_file,checksum,status,started_at) VALUES(?,?,?,'started',UTC_TIMESTAMP(6))");
            $ins->execute([$m['version'],$m['file'],$checksum]);
            try {
                foreach (statements($sql) as $statement) $pdo->exec($statement);
                $done = $pdo->prepare("UPDATE schema_migrations SET status='applied',applied_at=UTC_TIMESTAMP(6),error_text=NULL WHERE version=?");
                $done->execute([$m['version']]);
                echo "OK\n";
            } catch (Throwable $e) {
                $fail = $pdo->prepare("UPDATE schema_migrations SET status='failed',error_text=? WHERE version=?");
                $fail->execute([substr($e->getMessage(),0,1900),$m['version']]);
                throw $e;
            }
        }
    } finally {
        $release = $pdo->prepare('SELECT RELEASE_LOCK(?)'); $release->execute([$lockName]);
    }
}
