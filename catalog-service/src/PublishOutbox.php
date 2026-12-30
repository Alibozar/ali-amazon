<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
require __DIR__.'/Database.php';require __DIR__.'/OutboxPublisher.php';
try{echo (new \Alibozar\Catalog\OutboxPublisher(\Alibozar\Catalog\Database::connect()))->publish((int)($argv[1]??100)).PHP_EOL;}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
