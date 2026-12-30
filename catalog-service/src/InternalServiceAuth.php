<?php
declare(strict_types=1);
namespace Alibozar\Internal;

/** HMAC request verifier with body binding and a local atomic replay cache. */
final class InternalServiceAuth {
    public static function verify(
        string $expectedToken, string $expectedCaller, string $method, string $path,
        string $caller, string $timestamp, string $nonce, string $bodyDigest,
        string $signature, ?int $now = null, string $body = ''
    ): bool {
        if (strlen($expectedToken) < 32 || $caller === '' || !hash_equals($expectedCaller, $caller)) return false;
        if ($timestamp === '' || !ctype_digit($timestamp) || !preg_match('/^[a-f0-9]{32,128}$/', $nonce)) return false;
        if (!preg_match('/^[a-f0-9]{64}$/', $bodyDigest) || !preg_match('/^[a-f0-9]{64}$/', $signature)) return false;
        if (!hash_equals(hash('sha256', $body), $bodyDigest)) return false;
        $issuedAt = (int)$timestamp; $current = $now ?? time();
        if (abs($current - $issuedAt) > 60) return false;
        $canonical = strtoupper($method)."\n".$path."\n".$timestamp."\n".$caller."\n".$nonce."\n".$bodyDigest;
        $expected = hash_hmac('sha256', $canonical, $expectedToken);
        if (!hash_equals($expected, $signature)) return false;
        return self::claimNonce($caller, $nonce, $issuedAt, $current);
    }

    /** Atomic on one filesystem; use a shared Redis/database guard for multi-replica deployments. */
    private static function claimNonce(string $caller, string $nonce, int $issuedAt, int $now): bool {
        $dir = getenv('INTERNAL_AUTH_REPLAY_DIR') ?: sys_get_temp_dir().'/alibozar-internal-auth-replay';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) return false;
        $lock = @fopen($dir.'/.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) { if (is_resource($lock)) fclose($lock); return false; }
        try {
            $cutoff = $now - 120;
            foreach (glob($dir.'/*.nonce') ?: [] as $file) {
                $value = @file_get_contents($file);
                if ($value === false || (int)$value < $cutoff) @unlink($file);
            }
            $key = hash('sha256', $caller."\n".$nonce);
            $file = $dir.'/'.$key.'.nonce';
            if (is_file($file)) return false;
            $handle = @fopen($file, 'x');
            if ($handle === false) return false;
            fwrite($handle, (string)$issuedAt); fflush($handle); fclose($handle); @chmod($file, 0600);
            return true;
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }
}
