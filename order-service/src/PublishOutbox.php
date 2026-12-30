<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Alibozar\Order\Database; use Alibozar\Order\OutboxPublisher;
try { echo (new OutboxPublisher(Database::connect()))->publish((int)($argv[1]??100)).PHP_EOL; }
catch(Throwable $e) { fwrite(STDERR,$e->getMessage().PHP_EOL); exit(1); }
