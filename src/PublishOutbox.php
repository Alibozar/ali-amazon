<?php
declare(strict_types=1);
require __DIR__.'/Database.php';
require __DIR__.'/OutboxPublisher.php';
use Alibozar\Wms\Database;
use Alibozar\Wms\OutboxPublisher;
$publisher=new OutboxPublisher(Database::connect());
$count=$publisher->publish((int)($argv[1]??100));
fwrite(STDOUT,"published={$count}\n");
