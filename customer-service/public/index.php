<?php
declare(strict_types=1);
require __DIR__.'/../src/InternalServiceAuth.php';
require __DIR__.'/../src/CustomerApi.php';
try { (new CustomerApi())->run(); }
catch (DomainException $e) { http_response_code(400); header('Content-Type: application/json'); echo json_encode(['error'=>$e->getMessage()]); }
catch (Throwable $e) { http_response_code(503); header('Content-Type: application/json'); echo json_encode(['error'=>'service_unavailable']); }
