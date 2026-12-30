<?php
declare(strict_types=1);
require __DIR__.'/../src/Database.php';
require __DIR__.'/../src/HttpClient.php';
require __DIR__.'/../src/CheckoutRepository.php';
require __DIR__.'/../src/Http.php';
try{(new \Alibozar\Checkout\Http(new \Alibozar\Checkout\CheckoutRepository(\Alibozar\Checkout\Database::connect(),new \Alibozar\Checkout\HttpClient())))->dispatch();}
catch(\Throwable $e){http_response_code(503);header('Content-Type: application/json');echo json_encode(['error'=>'database_unavailable']);}
