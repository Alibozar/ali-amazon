<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Alibozar\Saga\Database;
use Alibozar\Saga\SagaOrchestrator;

$handler=new SagaOrchestrator(Database::connect());
$interval=max(5,min(300,(int)(getenv('SAGA_RECOVERY_INTERVAL_SECONDS')?:30)));
$batch=max(1,min(500,(int)(getenv('SAGA_RECOVERY_BATCH_SIZE')?:100)));
while(true) {
    try {
        $count=$handler->recoverExpired($batch);
        if($count>0) fwrite(STDOUT,'recovered='.$count.PHP_EOL);
    } catch(Throwable $e) {
        fwrite(STDERR,'saga recovery error: '.$e->getMessage().PHP_EOL);
    }
    sleep($interval);
}
