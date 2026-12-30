#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
php -l "$ROOT/scripts/migrate.php" >/dev/null
php -r '
$m=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
if (($m["format_version"]??0)!==1) exit(1);
$seen=[];
foreach($m["migrations"] as $x){
 foreach(["service","env_prefix","file","version"] as $k) if(empty($x[$k])) exit(2);
 if(!is_file(dirname($argv[1])."/../../".$x["file"])) exit(3);
 $key=$x["service"].":".$x["version"];
 if(isset($seen[$key])) exit(4);
 $seen[$key]=1;
}
if(count($seen)!==21) exit(5);
echo "manifest migrations=".count($seen)." PASS\n";
' "$ROOT/database/migrations/manifest.json"
grep -q "GET_LOCK" "$ROOT/scripts/migrate.php"
grep -q "hash_equals" "$ROOT/scripts/migrate.php"
grep -q "manual inspection required" "$ROOT/scripts/migrate.php"
echo "Phase 47 migration manager checks: PASS"
