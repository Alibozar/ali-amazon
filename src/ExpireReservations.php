<?php
declare(strict_types=1);
require __DIR__.'/Database.php';
require __DIR__.'/ReservationService.php';
use Alibozar\Wms\Database;
use Alibozar\Wms\ReservationService;
$db=Database::connect();
$service=new ReservationService($db,(int)(getenv('WMS_RESERVATION_TTL_MINUTES')?:15));
$count=$service->expire((int)($argv[1]??100));
fwrite(STDOUT,"expired={$count}\n");
