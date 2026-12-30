<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/../src/InternalServiceAuth.php';
require __DIR__.'/../src/Database.php';
require __DIR__.'/../src/CatalogService.php';
require __DIR__.'/../src/SellerDirectoryClient.php';
require __DIR__.'/../src/Http.php';
$http=new \Alibozar\Catalog\Http(new \Alibozar\Catalog\CatalogService(\Alibozar\Catalog\Database::connect()));
$http->dispatch();
