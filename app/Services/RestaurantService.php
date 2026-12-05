<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

final class RestaurantService
{
    public function tables(TenantContext $context): array
    {
        $this->authorize($context,'tables.view');
        return Database::all(
            'SELECT id,label,qr_token,is_active,branch_id,created_at
             FROM dining_tables WHERE tenant_id=? AND branch_id=? ORDER BY label,id',
            [$context->tenantId,$context->branchId]
        );
    }

    public function createTable(TenantContext $context,string $label): int
    {
        $this->authorize($context,'tables.manage');
        $label=trim($label);
        if($label===''||mb_strlen($label)>40)throw new \InvalidArgumentException('Table label is required and must be at most 40 characters.');
        $qrToken=bin2hex(random_bytes(16));
        $id=Database::insert(
            'INSERT INTO dining_tables(tenant_id,branch_id,label,qr_token,is_active) VALUES(?,?,?,?,1)',
            [$context->tenantId,$context->branchId,$label,$qrToken]
        );
        Database::run(
            "INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json)
             VALUES(?,?,'restaurant.table.created','dining_table',?,?)",
            [$context->tenantId,$context->userId,$id,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'label'=>$label],JSON_THROW_ON_ERROR)]
        );
        return $id;
    }

    public function setTableActive(TenantContext $context,int $tableId,bool $active): void
    {
        $this->authorize($context,'tables.manage');
        if($tableId<1)throw new \InvalidArgumentException('Invalid dining table identifier.');
        $table=Database::one(
            'SELECT id,is_active FROM dining_tables WHERE id=? AND tenant_id=? AND branch_id=?',
            [$tableId,$context->tenantId,$context->branchId]
        );
        if(!$table)throw new \DomainException('Dining table not found in selected tenant and branch.');
        if((int)$table['is_active']===(int)$active)return;
        Database::run(
            'UPDATE dining_tables SET is_active=? WHERE id=? AND tenant_id=? AND branch_id=?',
            [$active?1:0,$tableId,$context->tenantId,$context->branchId]
        );
        Database::run(
            "INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json)
             VALUES(?,?,'restaurant.table.status_changed','dining_table',?,?)",
            [$context->tenantId,$context->userId,$tableId,json_encode(['product_id'=>$context->productId,'is_active'=>$active,'branch_id'=>$context->branchId],JSON_THROW_ON_ERROR)]
        );
    }

    private function authorize(TenantContext $context,string $permission): void
    {
        (new ModuleAccessService())->requirePermission($context,'restaurant-operations',$permission);
    }
}
