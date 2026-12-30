<?php
declare(strict_types=1);
require __DIR__.'/../src/MediaApi.php';
try {(new MediaApi())->run();}
catch(Throwable $e){http_response_code(503);header('Content-Type: application/json');echo json_encode(['error'=>'service_unavailable']);}
