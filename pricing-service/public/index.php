<?php
declare(strict_types=1);
require __DIR__.'/../src/Database.php';
require __DIR__.'/../src/PricingRepository.php';
require __DIR__.'/../src/Http.php';
try { (new \Alibozar\Pricing\Http(new \Alibozar\Pricing\PricingRepository(\Alibozar\Pricing\Database::connect())))->dispatch(); }
catch (\Throwable $e) { http_response_code(503); header('Content-Type: application/json'); echo json_encode(['error'=>'database_unavailable']); }
