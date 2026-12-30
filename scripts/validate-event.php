<?php
declare(strict_types=1);
/** Lightweight dependency-free validator for ALIBOZAR Event Envelope v1. */
function validateEventEnvelope(array $e): array {
    $errors=[];
    if (!is_string($e['event_id']??null) || trim($e['event_id'])==='' || strlen($e['event_id'])>128) $errors[]='event_id must be a non-empty string (max 128)';
    if (!is_string($e['event_type']??null) || !preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/D',$e['event_type'])) $errors[]='event_type must be a dotted lowercase routing key';
    $occurred=$e['occurred_at']??null;
    if (!is_string($occurred) || !preg_match('/^\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}:\\d{2}(?:\\.\\d+)?(?:Z|[+-]\\d{2}:\\d{2})$/',$occurred) || strtotime($occurred)===false) $errors[]='occurred_at must be RFC3339 date-time';
    $hasData=is_array($e['data']??null) && !array_is_list($e['data']); $hasPayload=is_array($e['payload']??null) && !array_is_list($e['payload']);
    if (!$hasData && !$hasPayload) $errors[]='data or payload must be an object';
    if (isset($e['schema_version']) && $e['schema_version']!=='1.0') $errors[]='unsupported schema_version';
    return $errors;
}
if (PHP_SAPI==='cli' && isset($argv[1])) {
    $raw=file_get_contents($argv[1]); $doc=json_decode($raw,true);
    if (!is_array($doc)) { fwrite(STDERR,"Invalid JSON document\n"); exit(2); }
    $events=array_is_list($doc)?$doc:[$doc]; $failed=0;
    foreach($events as $i=>$event) {
        $errors=is_array($event)?validateEventEnvelope($event):['event must be an object'];
        if($errors){$failed++;fwrite(STDERR,'event['.$i.']: '.implode('; ',$errors).PHP_EOL);}
    }
    echo 'validated='.count($events).' failed='.$failed.PHP_EOL;
    exit($failed?1:0);
}
