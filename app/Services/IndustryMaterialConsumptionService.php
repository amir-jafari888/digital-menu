<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;
use DomainException;
use LogicException;
use Throwable;

/**
 * Explicit, per-order material plans for florist preparation and laundry processing.
 * Quantities are authored in each inventory item's base unit; no domain quantities
 * are inferred from free-text fields.
 */
final class IndustryMaterialConsumptionService
{
    private const INDUSTRIES = [
        'florist' => ['module'=>'florist-operations','table'=>'florist_orders','start_status'=>'preparing','basis'=>'per_order'],
        'laundry' => ['module'=>'laundry-operations','table'=>'laundry_orders','start_status'=>'washing','basis'=>'per_item'],
        'auto-repair' => ['module'=>'auto-repair-operations','table'=>'auto_repair_work_orders','start_status'=>'in_progress','basis'=>'per_order'],
        'car-wash' => ['module'=>'car-wash-operations','table'=>'car_wash_queue','start_status'=>'washing','basis'=>'per_order'],
        'cleaning' => ['module'=>'cleaning-operations','table'=>'cleaning_requests','start_status'=>'in_progress','basis'=>'per_order'],
        'service-company' => ['module'=>'service-company-operations','table'=>'service_work_orders','start_status'=>'in_progress','basis'=>'per_order'],
    ];

    public function saveRecipe(TenantContext $context,string $industry,int $recordId,mixed $lines): int
    {
        $definition=$this->definition($context,$industry);
        $this->authorize($context,$definition,'manage');
        (new ModuleAccessService())->requirePermission($context,'inventory-ledger','inventory.manage');
        if($recordId<1||!is_array($lines)||$lines===[]||count($lines)>100) {
            throw new \InvalidArgumentException('A material plan requires 1-100 explicit inventory lines.');
        }
        $normalized=[];
        foreach($lines as $line) {
            if(!is_array($line))throw new \InvalidArgumentException('Invalid material plan line.');
            if(!is_scalar($line['inventory_item_id']??null)||!is_scalar($line['quantity_per_basis']??null))throw new \InvalidArgumentException('Material item and quantity must be scalar values.');
            $itemId=(int)$line['inventory_item_id'];
            $quantity=trim((string)$line['quantity_per_basis']);
            if($itemId<1||!preg_match('/^\d{1,9}(?:\.\d{1,3})?$/',$quantity)||(float)$quantity<=0) {
                throw new \InvalidArgumentException('Each material requires an inventory item and positive base-unit quantity.');
            }
            $normalized[$itemId]=($normalized[$itemId]??0.0)+(float)$quantity;
        }
        ksort($normalized,SORT_NUMERIC);
        $pdo=Database::pdo();$ownsTransaction=!$pdo->inTransaction();if($ownsTransaction)$pdo->beginTransaction();
        try {
            $record=Database::one('SELECT id,status'.($industry==='laundry'?',item_count':'').' FROM '.$definition['table'].' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$recordId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$record)throw new DomainException('Operational record not found in the selected scope.');
            $allowed=match($industry){
                'florist'=>['pending','confirmed'],
                'laundry'=>['received','sorting'],
                'auto-repair'=>['received','inspecting','awaiting_approval','approved'],
                'car-wash'=>['queued'],
                'cleaning'=>['requested','scheduled','assigned'],
                'service-company'=>['requested','scheduled','assigned'],
                default=>[],
            };
            if(!in_array((string)$record['status'],$allowed,true))throw new DomainException('Material plan can only be changed before processing starts.');
            foreach($normalized as $itemId=>$quantity) {
                if(!Database::scalar('SELECT id FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND is_active=1 FOR UPDATE',[$itemId,$context->tenantId,$context->productId,$context->branchId])) {
                    throw new DomainException('A material item is not active in the current tenant, product and branch.');
                }
            }
            $existing=Database::one('SELECT id FROM industry_material_recipe_headers WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_id=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$industry,$recordId]);
            if($existing) {
                $recipeId=(int)$existing['id'];
                if(Database::scalar('SELECT id FROM industry_material_consumptions WHERE recipe_id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$recipeId,$context->tenantId,$context->productId,$context->branchId]))throw new DomainException('Material plan has already been consumed and is immutable.');
                Database::run('DELETE FROM industry_material_recipe_lines WHERE recipe_id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$recipeId,$context->tenantId,$context->productId,$context->branchId]);
                Database::run('UPDATE industry_material_recipe_headers SET quantity_basis=?,updated_at=NOW() WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$definition['basis'],$recipeId,$context->tenantId,$context->productId,$context->branchId]);
            } else {
                $recipeId=Database::insert('INSERT INTO industry_material_recipe_headers(tenant_id,product_id,branch_id,industry_slug,record_id,quantity_basis,created_by) VALUES(?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$industry,$recordId,$definition['basis'],$context->userId]);
            }
            foreach($normalized as $itemId=>$quantity) {
                Database::run('INSERT INTO industry_material_recipe_lines(recipe_id,tenant_id,product_id,branch_id,inventory_item_id,quantity_per_basis) VALUES(?,?,?,?,?,?)',[$recipeId,$context->tenantId,$context->productId,$context->branchId,$itemId,number_format($quantity,3,'.','')]);
            }
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'industry.material_plan.saved',$definition['table'],$recordId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'industry'=>$industry,'recipe_id'=>$recipeId,'basis'=>$definition['basis'],'line_count'=>count($normalized)],JSON_THROW_ON_ERROR)]);
            if($ownsTransaction)$pdo->commit();
            return $recipeId;
        } catch(Throwable $error) {
            if($ownsTransaction&&$pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
    }

    public function recipe(TenantContext $context,string $industry,int $recordId): ?array
    {
        $definition=$this->definition($context,$industry);
        $this->authorize($context,$definition,'view');
        (new ModuleAccessService())->requirePermission($context,'inventory-ledger','inventory.view');
        $recipe=Database::one('SELECT id,industry_slug,record_id,quantity_basis,created_at FROM industry_material_recipe_headers WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_id=?',[$context->tenantId,$context->productId,$context->branchId,$industry,$recordId]);
        if(!$recipe)return null;
        $recipe['lines']=Database::all('SELECT l.inventory_item_id,i.sku,i.name AS item_name,i.unit,l.quantity_per_basis FROM industry_material_recipe_lines l JOIN inventory_items i ON i.id=l.inventory_item_id AND i.tenant_id=l.tenant_id AND i.product_id=l.product_id AND i.branch_id=l.branch_id WHERE l.recipe_id=? AND l.tenant_id=? AND l.product_id=? AND l.branch_id=? ORDER BY l.inventory_item_id',[(int)$recipe['id'],$context->tenantId,$context->productId,$context->branchId]);
        $recipe['consumption']=Database::one('SELECT id,quantity_basis_count,created_at FROM industry_material_consumptions WHERE recipe_id=? AND tenant_id=? AND product_id=? AND branch_id=?',[(int)$recipe['id'],$context->tenantId,$context->productId,$context->branchId]);
        return $recipe;
    }

    /**
     * Consume a configured parts/material plan when one exists. This keeps
     * non-material jobs usable while making every explicitly configured plan
     * atomic with the workflow transition and Inventory ledger.
     */
    public function consumeForRecordIfConfigured(TenantContext $context,string $industry,int $recordId): int
    {
        $definition=$this->definition($context,$industry);
        $this->authorize($context,$definition,'manage');
        if(!Database::scalar('SELECT id FROM industry_material_recipe_headers WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_id=?',[$context->tenantId,$context->productId,$context->branchId,$industry,$recordId]))return 0;
        return $this->consumeForRecord($context,$industry,$recordId);
    }

    /** Called inside IndustryVerticalService's transition transaction. */
    public function consumeForRecord(TenantContext $context,string $industry,int $recordId): int
    {
        $pdo=Database::pdo();
        if(!$pdo->inTransaction())throw new LogicException('Material consumption must share the vertical transition transaction.');
        $definition=$this->definition($context,$industry);
        $record=Database::one('SELECT id,status'.($industry==='laundry'?',item_count':'').' FROM '.$definition['table'].' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$recordId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$record)throw new DomainException('Operational record not found for material consumption.');
        $recipe=Database::one('SELECT id,quantity_basis FROM industry_material_recipe_headers WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_id=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$industry,$recordId]);
        if(!$recipe){
            if($industry==='laundry'&&!(new EntitlementService())->allows($context,'inventory.enabled'))return 0;
            throw new DomainException('An explicit material plan is required before processing can start.');
        }
        $existing=Database::one('SELECT id FROM industry_material_consumptions WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_id=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$industry,$recordId]);
        if($existing)return (int)$existing['id'];
        $basisCount=$industry==='laundry'?(int)$record['item_count']:1;
        if($basisCount<1)throw new DomainException('Material consumption basis must be positive.');
        $lines=Database::all('SELECT inventory_item_id,quantity_per_basis FROM industry_material_recipe_lines WHERE recipe_id=? AND tenant_id=? AND product_id=? AND branch_id=? ORDER BY inventory_item_id FOR UPDATE',[(int)$recipe['id'],$context->tenantId,$context->productId,$context->branchId]);
        if($lines===[])throw new DomainException('Material plan has no configured lines.');
        $requirements=[];
        foreach($lines as $line) {
            $itemId=(int)$line['inventory_item_id'];
            $requirements[$itemId]=($requirements[$itemId]??0.0)+(float)$line['quantity_per_basis']*$basisCount;
        }
        ksort($requirements,SORT_NUMERIC);
        $locked=[];
        foreach($requirements as $itemId=>$required) {
            $item=Database::one('SELECT id,quantity_on_hand,reserved_quantity,unit_cost FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND is_active=1 FOR UPDATE',[$itemId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$item)throw new DomainException('A configured material is no longer active in the current scope.');
            if((float)$item['quantity_on_hand']-(float)$item['reserved_quantity']+0.000001<$required)throw new DomainException('Insufficient unreserved stock for material item #'.$itemId.'.');
            $locked[$itemId]=$item;
        }
        $consumptionId=Database::insert('INSERT INTO industry_material_consumptions(tenant_id,product_id,branch_id,industry_slug,record_id,recipe_id,quantity_basis_count,created_by) VALUES(?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$industry,$recordId,(int)$recipe['id'],$basisCount,$context->userId]);
        foreach($requirements as $itemId=>$required) {
            $quantity=number_format($required,3,'.','');$item=$locked[$itemId];
            $changed=Database::run('UPDATE inventory_items SET quantity_on_hand=quantity_on_hand-? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND quantity_on_hand-reserved_quantity>=?',[$quantity,$itemId,$context->tenantId,$context->productId,$context->branchId,$quantity])->rowCount();
            if($changed!==1)throw new DomainException('Inventory changed while posting material consumption.');
            Database::run('INSERT INTO inventory_movements(tenant_id,product_id,branch_id,item_id,movement_type,quantity_delta,unit_cost,reference_type,reference_id,note,actor_user_id) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$itemId,'consumption','-'.$quantity,$item['unit_cost'],'industry_material',$consumptionId,$industry.' record #'.$recordId.' material consumption',$context->userId]);
            Database::run('INSERT INTO industry_material_consumption_lines(consumption_id,tenant_id,product_id,branch_id,inventory_item_id,quantity,unit_cost) VALUES(?,?,?,?,?,?,?)',[$consumptionId,$context->tenantId,$context->productId,$context->branchId,$itemId,$quantity,$item['unit_cost']]);
        }
        Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'industry.materials.consumed',$definition['table'],$recordId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'industry'=>$industry,'consumption_id'=>$consumptionId,'basis_count'=>$basisCount,'line_count'=>count($requirements)],JSON_THROW_ON_ERROR)]);
        return $consumptionId;
    }

    private function definition(TenantContext $context,string $industry): array
    {
        if(!isset(self::INDUSTRIES[$industry]))throw new DomainException('Explicit material plans are supported only for florist and laundry workflows.');
        // Products are global catalog records; tenant ownership is established by the active subscription,
        // not by a tenant_id column on saas_products.
        (new ProductAccessService())->assertOperational($context);
        $actual=(string)Database::scalar('SELECT i.slug FROM saas_products p JOIN industries i ON i.id=p.industry_id WHERE p.id=?',[$context->productId]);
        if($actual!==$industry)throw new DomainException('Material plan industry does not match the selected product.');
        return ['industry'=>$industry]+self::INDUSTRIES[$industry];
    }

    private function authorize(TenantContext $context,array $definition,string $action): void
    {
        (new ModuleAccessService())->requirePermission($context,$definition['module'],'industry.'.$definition['industry'].'.'.$action);
    }
}
