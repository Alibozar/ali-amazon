<?php
declare(strict_types=1);
namespace Alibozar\Saga;
use PDO;
final class StatusApi {
    public function __construct(private PDO $db) {}
    public function get(string $orderId): ?array {
        $q=$this->db->prepare('SELECT * FROM sagas WHERE order_id=?'); $q->execute([$orderId]); $s=$q->fetch();
        if(!$s) return null;
        $steps=$this->db->prepare('SELECT step_name,step_status,correlation_id,details,created_at FROM saga_steps WHERE saga_id=? ORDER BY id');
        $steps->execute([$s['id']]); $s['steps']=$steps->fetchAll(); return $s;
    }
}
