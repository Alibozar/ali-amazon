<?php
declare(strict_types=1);
require __DIR__.'/../src/OpenSearchClient.php';require __DIR__.'/../src/Http.php';
$client=new \Alibozar\Search\OpenSearchClient();
try{$client->ensureIndex();}catch(\Throwable $e){/* API will return a clear unavailable response until OpenSearch is ready. */}
(new \Alibozar\Search\Http($client))->dispatch();
