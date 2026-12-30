<?php
declare(strict_types=1);
namespace Alibozar\Fulfillment;
use PDO;
use RuntimeException;

/** Warehouse workforce registry, task assignment and operational read model. */
final class WarehouseStaffService {
    public function __construct(private PDO $db) {}
    private static function uuid(): string { $b=random_bytes(16); $b[6]=chr((ord($b[6])&15)|64); $b[8]=chr((ord($b[8])&63)|128); $h=bin2hex($b); return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20); }
    private function staff(string $id): array { $q=$this->db->prepare('SELECT * FROM fulfillment_warehouse_staff WHERE id=?'); $q->execute([$id]); $r=$q->fetch(); if(!$r) throw new RuntimeException('warehouse_staff_not_found'); return $r; }
    public function createStaff(array $v): array {
        $name=trim((string)($v['display_name']??'')); $warehouse=trim((string)($v['warehouse_id']??'')); $role=(string)($v['role']??'OPERATOR');
        if($name===''||strlen($name)>120||$warehouse===''||strlen($warehouse)>64||!in_array($role,['OPERATOR','PICKER','PACKER','SUPERVISOR'],true)) throw new RuntimeException('invalid_staff_payload');
        $id=self::uuid(); $now=gmdate('Y-m-d H:i:s.u'); $q=$this->db->prepare('INSERT INTO fulfillment_warehouse_staff(id,identity_user_id,warehouse_id,display_name,role,status,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?)');
        $q->execute([$id,isset($v['identity_user_id'])?(string)$v['identity_user_id']:null,$warehouse,$name,$role,'ACTIVE',$now,$now]); return $this->staff($id);
    }
    public function listStaff(string $warehouse=''): array { $sql='SELECT id,identity_user_id,warehouse_id,display_name,role,status,created_at,updated_at FROM fulfillment_warehouse_staff'; $args=[]; if($warehouse!==''){ $sql.=' WHERE warehouse_id=?'; $args[]=$warehouse; } $sql.=' ORDER BY warehouse_id,display_name'; $q=$this->db->prepare($sql); $q->execute($args); return $q->fetchAll(); }
    public function updateStaffStatus(string $id,string $status): array { if(!in_array($status,['ACTIVE','INACTIVE'],true)) throw new RuntimeException('invalid_staff_status'); $this->staff($id); $q=$this->db->prepare('UPDATE fulfillment_warehouse_staff SET status=?,updated_at=? WHERE id=?'); $q->execute([$status,gmdate('Y-m-d H:i:s.u'),$id]); return $this->staff($id); }
    public function assignTask(string $taskId,string $staffId): array {
        $this->db->beginTransaction(); try { $q=$this->db->prepare('SELECT * FROM fulfillment_picking_tasks WHERE id=? FOR UPDATE'); $q->execute([$taskId]); $task=$q->fetch(); if(!$task) throw new RuntimeException('picking_task_not_found'); if(!in_array($task['status'],['OPEN','IN_PROGRESS'],true)) throw new RuntimeException('picking_task_not_assignable'); $sq=$this->db->prepare('SELECT * FROM fulfillment_warehouse_staff WHERE id=? FOR UPDATE'); $sq->execute([$staffId]); $staff=$sq->fetch(); if(!$staff) throw new RuntimeException('warehouse_staff_not_found'); if($staff['status']!=='ACTIVE') throw new RuntimeException('warehouse_staff_inactive'); if($staff['warehouse_id']!==$task['warehouse_id']) throw new RuntimeException('staff_warehouse_mismatch'); if(!in_array($staff['role'],['OPERATOR','PICKER','SUPERVISOR'],true)) throw new RuntimeException('staff_role_not_allowed'); $this->db->prepare('UPDATE fulfillment_picking_tasks SET assigned_to=?,updated_at=? WHERE id=?')->execute([$staffId,gmdate('Y-m-d H:i:s.u'),$taskId]); $this->db->commit(); $q=$this->db->prepare('SELECT * FROM fulfillment_picking_tasks WHERE id=?'); $q->execute([$taskId]); return $q->fetch(); } catch(\Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }
    public function queue(string $warehouse=''): array { $sql="SELECT t.id,t.shipment_id,t.warehouse_id,t.status,t.assigned_to,t.created_at,t.updated_at,s.order_id FROM fulfillment_picking_tasks t JOIN fulfillment_shipments s ON s.id=t.shipment_id WHERE t.status IN ('OPEN','IN_PROGRESS')"; $args=[]; if($warehouse!==''){ $sql.=' AND t.warehouse_id=?'; $args[]=$warehouse; } $sql.=' ORDER BY t.created_at ASC LIMIT 500'; $q=$this->db->prepare($sql); $q->execute($args); return $q->fetchAll(); }
    public function dashboard(string $warehouse=''): array {
        $where=$warehouse!==''?' WHERE warehouse_id=?':''; $args=$warehouse!==''?[$warehouse]:[];
        $q=$this->db->prepare("SELECT COUNT(*) total, SUM(status='ACTIVE') active, SUM(status='INACTIVE') inactive FROM fulfillment_warehouse_staff".$where); $q->execute($args); $staff=$q->fetch()?:[];
        $q=$this->db->prepare("SELECT COUNT(*) open_tasks,SUM(status='IN_PROGRESS') in_progress FROM fulfillment_picking_tasks".($warehouse!==''?' WHERE warehouse_id=?':'')); $q->execute($args); $tasks=$q->fetch()?:[];
        $q=$this->db->prepare("SELECT COUNT(*) shipments, SUM(status='PICKED') picked, SUM(status='PACKED') packed, SUM(status='PENDING_PICKING') pending_picking FROM fulfillment_shipments".($warehouse!==''?' WHERE warehouse_id=?':'')); $q->execute($args); $shipments=$q->fetch()?:[];
        return ['warehouse_id'=>$warehouse?:null,'staff'=>$staff,'tasks'=>$tasks,'shipments'=>$shipments,'generated_at'=>gmdate(DATE_ATOM)];
    }
}
