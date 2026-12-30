<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Alibozar\Payment\Database; use Alibozar\Payment\Http; use Alibozar\Payment\PaymentService;
(new Http(new PaymentService(Database::connect())))->dispatch();
