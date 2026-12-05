<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;
use DomainException;
use LogicException;
use Throwable;

/**
 * Recipe/BOM integration for restaurant and cafe menu products.
 * All recipe quantities are stored in the inventory item's base unit.
 */
final class InventoryRecipeService
{
    public function saveRecipe(TenantContext $context,int $catalogProductId,array $input): int
    {
        $this->authorize($context);
        $name=trim((string)($input['name']??''));
        $code=strtoupper(trim((string)($input['code']??('RECIPE-'.$catalogProductId))));
        $lines=$input['lines']??[];
        if($catalogProductId<1||$name===''||mb_strlen($name)>160||!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,59}$/',$code)||!is_array($lines)||$lines===[]||count($lines)>100) {
            throw new \InvalidArgumentException('Recipe requires a valid catalog product, code, name and 1-100 ingredient lines.');
        }
        $normalized=[];
        foreach($lines as $line) {
            if(!is_array($line))throw new \InvalidArgumentException('Invalid recipe line.');
            $itemId=(int)($line['inventory_item_id']??0);
            $quantity=trim((string)($line['quantity_per_unit']??''));
            if($itemId<1||!preg_match('/^\d{1,11}(?:\.\d{1,3})?$/',$quantity)||(float)$quantity<=0) {
                throw new \InvalidArgumentException('Recipe ingredient and positive base-unit quantity are required.');
            }
            $normalized[$itemId]=($normalized[$itemId]??0.0)+(float)$quantity;
        }
        ksort($normalized,SORT_NUMERIC);

        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            if(!Database::scalar('SELECT id FROM products WHERE id=? AND tenant_id=? AND is_available=1 FOR UPDATE',[$catalogProductId,$context->tenantId])) {
                throw new DomainException('Catalog product not found in current tenant.');
            }
            $existing=Database::one('SELECT id FROM inventory_recipe_headers WHERE tenant_id=? AND product_id=? AND branch_id=? AND catalog_product_id=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$catalogProductId]);
            foreach($normalized as $itemId=>$quantity) {
                if(!Database::scalar('SELECT id FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND is_active=1 FOR UPDATE',[$itemId,$context->tenantId,$context->productId,$context->branchId])) {
                    throw new DomainException('Recipe ingredient is not available in the current tenant, product and branch.');
                }
            }
            if($existing) {
                $recipeId=(int)$existing['id'];
                Database::run('UPDATE inventory_recipe_headers SET recipe_code=?,recipe_name=?,is_active=1 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$code,$name,$recipeId,$context->tenantId,$context->productId,$context->branchId]);
                Database::run('DELETE FROM inventory_recipe_lines WHERE recipe_id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$recipeId,$context->tenantId,$context->productId,$context->branchId]);
            } else {
                $recipeId=Database::insert('INSERT INTO inventory_recipe_headers(tenant_id,product_id,branch_id,catalog_product_id,recipe_code,recipe_name,created_by) VALUES(?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$catalogProductId,$code,$name,$context->userId]);
            }
            foreach($normalized as $itemId=>$quantity) {
                Database::run('INSERT INTO inventory_recipe_lines(recipe_id,tenant_id,product_id,branch_id,inventory_item_id,quantity_per_unit) VALUES(?,?,?,?,?,?)',[$recipeId,$context->tenantId,$context->productId,$context->branchId,$itemId,number_format($quantity,3,'.','')]);
            }
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'inventory.recipe.saved','inventory_recipe',$recipeId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'catalog_product_id'=>$catalogProductId,'ingredient_count'=>count($normalized)],JSON_THROW_ON_ERROR)]);
            $pdo->commit();return $recipeId;
        } catch(Throwable $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $e;
        }
    }

    public function listRecipes(TenantContext $context,int $limit=100): array
    {
        $this->authorize($context);
        $limit=max(1,min(200,$limit));
        $recipes=Database::all('SELECT h.id,h.catalog_product_id,h.recipe_code,h.recipe_name,h.is_active,p.name AS catalog_product_name,h.created_at FROM inventory_recipe_headers h JOIN products p ON p.id=h.catalog_product_id AND p.tenant_id=h.tenant_id WHERE h.tenant_id=? AND h.product_id=? AND h.branch_id=? ORDER BY p.name,h.id LIMIT '.$limit,[$context->tenantId,$context->productId,$context->branchId]);
        foreach($recipes as &$recipe) {
            $recipe['lines']=Database::all('SELECT l.inventory_item_id,i.sku,i.name AS inventory_item_name,i.unit,l.quantity_per_unit FROM inventory_recipe_lines l JOIN inventory_items i ON i.id=l.inventory_item_id AND i.tenant_id=l.tenant_id AND i.product_id=l.product_id AND i.branch_id=l.branch_id WHERE l.recipe_id=? AND l.tenant_id=? AND l.product_id=? AND l.branch_id=? ORDER BY i.name,i.id',[(int)$recipe['id'],$context->tenantId,$context->productId,$context->branchId]);
        }
        unset($recipe);
        return $recipes;
    }

    /**
     * Must be called inside the caller's transaction after the kitchen ticket is locked.
     * Returns the consumption header id, or 0 when no recipes are configured for this order.
     */
    public function consumeForKitchenTicket(TenantContext $context,int $ticketId): int
    {
        $pdo=Database::pdo();
        if(!$pdo->inTransaction())throw new LogicException('Recipe consumption must share the kitchen transition transaction.');

        $ticket=Database::one(
            'SELECT k.id,k.order_id,k.status FROM hospitality_kitchen_tickets k
             JOIN orders o ON o.id=k.order_id AND o.tenant_id=k.tenant_id AND o.branch_id=k.branch_id AND o.saas_product_id=k.product_id
             WHERE k.id=? AND k.tenant_id=? AND k.product_id=? AND k.branch_id=?',
            [$ticketId,$context->tenantId,$context->productId,$context->branchId]
        );
        if(!$ticket)throw new DomainException('Kitchen ticket not found for recipe consumption.');
        $existing=Database::one('SELECT id FROM inventory_recipe_consumptions WHERE tenant_id=? AND product_id=? AND branch_id=? AND kitchen_ticket_id=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$ticketId]);
        if($existing)return (int)$existing['id'];

        $rows=Database::all(
            'SELECT rl.inventory_item_id,rl.quantity_per_unit,oi.quantity AS ordered_quantity
             FROM order_items oi
             JOIN inventory_recipe_headers rh ON rh.catalog_product_id=oi.product_id AND rh.tenant_id=? AND rh.product_id=? AND rh.branch_id=? AND rh.is_active=1
             JOIN inventory_recipe_lines rl ON rl.recipe_id=rh.id AND rl.tenant_id=rh.tenant_id AND rl.product_id=rh.product_id AND rl.branch_id=rh.branch_id
             WHERE oi.order_id=? AND oi.product_id IS NOT NULL
             ORDER BY rl.inventory_item_id,oi.id FOR UPDATE',
            [$context->tenantId,$context->productId,$context->branchId,(int)$ticket['order_id']]
        );
        if($rows===[])return 0;
        // Kitchen transition authorization is enforced by HospitalityService; this internal ledger posting must not require the operator to manage inventory.
        $requirements=[];
        foreach($rows as $row) {
            $itemId=(int)$row['inventory_item_id'];
            $requirements[$itemId]=($requirements[$itemId]??0.0)+(float)$row['quantity_per_unit']*(int)$row['ordered_quantity'];
        }
        ksort($requirements,SORT_NUMERIC);
        $locked=[];
        foreach($requirements as $itemId=>$required) {
            $item=Database::one('SELECT id,quantity_on_hand,reserved_quantity,unit_cost FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND is_active=1 FOR UPDATE',[$itemId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$item)throw new DomainException('A recipe ingredient is no longer available in this branch.');
            $available=(float)$item['quantity_on_hand']-(float)$item['reserved_quantity'];
            if($available+0.000001<$required)throw new DomainException('Insufficient unreserved inventory for recipe ingredient #'.$itemId.'.');
            $locked[$itemId]=$item;
        }

        $key='kitchen-ticket:'.$ticketId;
        $consumptionId=Database::insert('INSERT INTO inventory_recipe_consumptions(tenant_id,product_id,branch_id,kitchen_ticket_id,order_id,idempotency_key,created_by) VALUES(?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$ticketId,(int)$ticket['order_id'],$key,$context->userId]);
        foreach($requirements as $itemId=>$required) {
            $quantity=number_format($required,3,'.','');
            $item=$locked[$itemId];
            $changed=Database::run('UPDATE inventory_items SET quantity_on_hand=quantity_on_hand-? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND quantity_on_hand-reserved_quantity>=?',[$quantity,$itemId,$context->tenantId,$context->productId,$context->branchId,$quantity])->rowCount();
            if($changed!==1)throw new DomainException('Inventory changed while consuming recipe ingredients.');
            Database::run('INSERT INTO inventory_movements(tenant_id,product_id,branch_id,item_id,movement_type,quantity_delta,unit_cost,reference_type,reference_id,note,actor_user_id) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$itemId,'consumption','-'.$quantity,$item['unit_cost'],'kitchen_ticket',$ticketId,'Recipe consumption for order #'.(int)$ticket['order_id'],$context->userId]);
            Database::run('INSERT INTO inventory_recipe_consumption_lines(consumption_id,inventory_item_id,quantity,unit_cost) VALUES(?,?,?,?)',[$consumptionId,$itemId,$quantity,$item['unit_cost']]);
        }
        Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'inventory.recipe.consumed','inventory_recipe_consumption',$consumptionId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'ticket_id'=>$ticketId,'order_id'=>(int)$ticket['order_id'],'ingredient_count'=>count($requirements)],JSON_THROW_ON_ERROR)]);
        return $consumptionId;
    }

    private function authorize(TenantContext $context): void
    {
        (new ModuleAccessService())->requirePermission($context,'inventory-ledger','inventory.manage');
    }
}
