<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;
use DomainException;
use Throwable;

/** Item-level traceability and quality workflow for laundry intake. */
final class LaundryItemService
{
    public function addItems(TenantContext $context,int $orderId,mixed $items): array
    {
        $this->assertIndustry($context);
        $this->authorize($context,'manage');
        if($orderId<1||!is_array($items)||$items===[]||count($items)>50)throw new \InvalidArgumentException('A laundry intake requires 1-50 explicitly identified items.');
        $normalized=[];$labels=[];
        foreach($items as $item) {
            if(!is_array($item)||!is_scalar($item['label_code']??null)||!is_scalar($item['item_type']??null))throw new \InvalidArgumentException('Each laundry item requires a label and item type.');
            $label=strtoupper(trim((string)$item['label_code']));$type=trim((string)$item['item_type']);
            $color=isset($item['color'])&&is_scalar($item['color'])?trim((string)$item['color']):'';
            $notes=isset($item['condition_notes'])&&is_scalar($item['condition_notes'])?trim((string)$item['condition_notes']):'';
            if(!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,39}$/',$label)||$type===''||mb_strlen($type)>60||mb_strlen($color)>40||mb_strlen($notes)>255)throw new \InvalidArgumentException('Laundry item label, type, color or notes are invalid.');
            if(isset($labels[$label]))throw new \InvalidArgumentException('Laundry item labels must be unique within the intake.');
            $labels[$label]=true;$normalized[]=['label'=>$label,'type'=>$type,'color'=>$color,'notes'=>$notes];
        }
        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            $order=Database::one('SELECT id,status,item_count FROM laundry_orders WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$orderId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$order||!in_array((string)$order['status'],['received','sorting'],true))throw new DomainException('Laundry items can only be registered before washing starts.');
            $existing=(int)Database::scalar('SELECT COUNT(*) FROM laundry_order_items WHERE order_id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$orderId,$context->tenantId,$context->productId,$context->branchId]);
            if($existing+count($normalized)>(int)$order['item_count'])throw new DomainException('Registered laundry items cannot exceed the accepted item count.');
            foreach($normalized as $item) {
                Database::run("INSERT INTO laundry_order_items(tenant_id,product_id,branch_id,order_id,label_code,item_type,color,condition_notes,status,created_by) VALUES(?,?,?,?,?,?,?,?,'received',?)",[$context->tenantId,$context->productId,$context->branchId,$orderId,$item['label'],$item['type'],$item['color'],$item['notes'],$context->userId]);
            }
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'laundry.items.registered','laundry_order',$orderId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'added'=>count($normalized),'total'=>count($normalized)+$existing],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
            return $this->listItems($context,$orderId);
        } catch(Throwable $error) { if($pdo->inTransaction())$pdo->rollBack();throw $error; }
    }

    public function listItems(TenantContext $context,int $orderId): array
    {
        $this->assertIndustry($context);$this->authorize($context,'view');
        if(!Database::scalar('SELECT id FROM laundry_orders WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$orderId,$context->tenantId,$context->productId,$context->branchId]))throw new DomainException('Laundry order not found in the selected scope.');
        return Database::all('SELECT id,label_code,item_type,color,condition_notes,status,created_at,updated_at FROM laundry_order_items WHERE order_id=? AND tenant_id=? AND product_id=? AND branch_id=? ORDER BY id',[$orderId,$context->tenantId,$context->productId,$context->branchId]);
    }

    public function transitionItem(TenantContext $context,int $orderId,int $itemId,string $nextStatus): array
    {
        $this->assertIndustry($context);$this->authorize($context,'manage');
        $allowed=[
            'received'=>['sorted'],
            'sorted'=>['washing'],
            'washing'=>['drying'],
            'drying'=>['ironing'],
            'ironing'=>['quality_check'],
            'quality_check'=>['quality_failed','ready'],
            'quality_failed'=>['ironing'],
            'ready'=>['delivered'],
            'delivered'=>[],
            'damaged'=>[],
            'lost'=>[],
        ];
        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            $item=Database::one('SELECT id,status FROM laundry_order_items WHERE id=? AND order_id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$itemId,$orderId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$item)throw new DomainException('Laundry item not found in the selected order scope.');
            $current=(string)$item['status'];
            if($current===$nextStatus){$pdo->commit();return $this->listItems($context,$orderId);}
            if(in_array($nextStatus,['damaged','lost'],true)) {
                if(in_array($current,['delivered','damaged','lost'],true))throw new DomainException('Delivered or terminal laundry items cannot be changed.');
            } elseif(!in_array($nextStatus,$allowed[$current]??[],true))throw new DomainException('Laundry item transition is not allowed.');
            Database::run('UPDATE laundry_order_items SET status=?,updated_at=NOW() WHERE id=? AND order_id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$nextStatus,$itemId,$orderId,$context->tenantId,$context->productId,$context->branchId]);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'laundry.item.transition','laundry_order_item',$itemId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'order_id'=>$orderId,'from'=>$current,'to'=>$nextStatus],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
            return $this->listItems($context,$orderId);
        } catch(Throwable $error) { if($pdo->inTransaction())$pdo->rollBack();throw $error; }
    }

    /** Called inside the parent laundry workflow transition transaction. */
    public function assertParentTransition(TenantContext $context,int $orderId,string $nextStatus): void
    {
        $required=match($nextStatus){
            'washing'=>'sorted',
            'drying'=>'washing',
            'ironing'=>'drying',
            'ready'=>'ready',
            'delivered'=>'delivered',
            default=>null,
        };
        if($required===null)return;
        $order=Database::one('SELECT item_count FROM laundry_orders WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$orderId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$order)throw new DomainException('Laundry order not found for item-level workflow validation.');
        $items=Database::all('SELECT id,status FROM laundry_order_items WHERE order_id=? AND tenant_id=? AND product_id=? AND branch_id=? ORDER BY id FOR UPDATE',[$orderId,$context->tenantId,$context->productId,$context->branchId]);
        if(count($items)!==(int)$order['item_count'])throw new DomainException('Every accepted laundry item must have a unique label before processing can advance.');
        foreach($items as $item)if((string)$item['status']!==$required)throw new DomainException('Every laundry item must reach '.$required.' before the parent order can advance.');
    }

    private function assertIndustry(TenantContext $context): void
    {
        (new ProductAccessService())->assertOperational($context);
        $industry=(string)Database::scalar('SELECT i.slug FROM saas_products p JOIN industries i ON i.id=p.industry_id WHERE p.id=?',[$context->productId]);
        if($industry!=='laundry')throw new DomainException('Laundry item operations require a Laundry product context.');
    }

    private function authorize(TenantContext $context,string $action): void
    {
        (new ModuleAccessService())->requirePermission($context,'laundry-operations','industry.laundry.'.$action);
    }
}
