<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Alibozar\Fulfillment\Database; use Alibozar\Fulfillment\Http; use Alibozar\Fulfillment\FulfillmentService; use Alibozar\Fulfillment\WarehouseOpsService; use Alibozar\Fulfillment\WarehouseStaffService;
$db=Database::connect(); (new Http(new FulfillmentService($db),new WarehouseOpsService($db),new WarehouseStaffService($db)))->dispatch();
