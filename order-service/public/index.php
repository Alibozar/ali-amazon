<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
require dirname(__DIR__).'/src/InternalServiceAuth.php';
use Alibozar\Order\Database;
use Alibozar\Order\Http;
use Alibozar\Order\OrderService;
(new Http(new OrderService(Database::connect())))->dispatch();
