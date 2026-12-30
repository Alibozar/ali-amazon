<?php
declare(strict_types=1);
require __DIR__.'/../src/Database.php';
require __DIR__.'/../src/PricingClient.php';
require __DIR__.'/../src/CartRepository.php';
require __DIR__.'/../src/Http.php';
try{(new \Alibozar\Cart\Http(new \Alibozar\Cart\CartRepository(\Alibozar\Cart\Database::connect(),new \Alibozar\Cart\PricingClient())))->dispatch();}
catch(\Throwable $e){http_response_code(503);header('Content-Type: application/json');echo json_encode(['error'=>'database_unavailable']);}
