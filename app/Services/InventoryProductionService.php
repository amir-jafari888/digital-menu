<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;
use DomainException;
use Throwable;

final class InventoryProductionService
{
    public function saveRecipe(TenantContext $context,array $input): int
    {
        $this->authorize($context);
        $code=strtoupper(trim((string)($input['code']??'')));$name=trim((string)($input['name']??''));
        $outputId=(int)($input['output_item_id']??0);$outputQty=$this->decimal($input['output_quantity']??'1');
        $lines=$input['lines']??[];
        if(!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,59}$/',$code)||$name===''||mb_strlen($name)>160||$outputId<1||(float)$outputQty<=0||!is_array($lines)||$lines===[]||count($lines)>100)throw new \InvalidArgumentException('Production recipe requires code, name, output item and 1-100 component lines.');
        $normalized=[];
        foreach($lines as $line){
            if(!is_array($line))throw new \InvalidArgumentException('Invalid production recipe component.');
            $id=(int)($line['inventory_item_id']??0);$quantity=$this->decimal($line['quantity_per_batch']??'0');
            if($id<1||(float)$quantity<=0||$id===$outputId)throw new \InvalidArgumentException('Production component must be positive and different from the output item.');
            $normalized[$id]=($normalized[$id]??0.0)+(float)$quantity;
        }
        ksort($normalized,SORT_NUMERIC);
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            if(!Database::scalar('SELECT id FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND is_active=1 FOR UPDATE',[$outputId,$context->tenantId,$context->productId,$context->branchId]))throw new DomainException('Production output item is outside the current inventory scope.');
            foreach($normalized as $id=>$quantity)if(!Database::scalar('SELECT id FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND is_active=1 FOR UPDATE',[$id,$context->tenantId,$context->productId,$context->branchId]))throw new DomainException('Production component is outside the current inventory scope.');
            $existing=Database::one('SELECT id FROM inventory_production_recipes WHERE tenant_id=? AND product_id=? AND branch_id=? AND recipe_code=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$code]);
            if($existing){
                $id=(int)$existing['id'];
                Database::run('UPDATE inventory_production_recipes SET recipe_name=?,output_item_id=?,output_quantity=?,is_active=1 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$name,$outputId,$outputQty,$id,$context->tenantId,$context->productId,$context->branchId]);
                Database::run('DELETE FROM inventory_production_recipe_lines WHERE recipe_id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$id,$context->tenantId,$context->productId,$context->branchId]);
            }else{
                $id=Database::insert('INSERT INTO inventory_production_recipes(tenant_id,product_id,branch_id,recipe_code,recipe_name,output_item_id,output_quantity,created_by) VALUES(?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$code,$name,$outputId,$outputQty,$context->userId]);
            }
            foreach($normalized as $itemId=>$quantity)Database::run('INSERT INTO inventory_production_recipe_lines(recipe_id,tenant_id,product_id,branch_id,inventory_item_id,quantity_per_batch) VALUES(?,?,?,?,?,?)',[$id,$context->tenantId,$context->productId,$context->branchId,$itemId,number_format($quantity,3,'.','')]);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'inventory.production.recipe.saved','inventory_production_recipe',$id,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'output_item_id'=>$outputId,'component_count'=>count($normalized)],JSON_THROW_ON_ERROR)]);
            $pdo->commit();return $id;
        }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    }

    public function recipes(TenantContext $context,int $limit=100): array
    {
        $this->authorize($context);$limit=max(1,min(200,$limit));
        return Database::all('SELECT r.id,r.recipe_code,r.recipe_name,r.output_item_id,o.sku AS output_sku,o.name AS output_name,r.output_quantity,r.is_active,r.created_at FROM inventory_production_recipes r JOIN inventory_items o ON o.id=r.output_item_id AND o.tenant_id=r.tenant_id AND o.product_id=r.product_id AND o.branch_id=r.branch_id WHERE r.tenant_id=? AND r.product_id=? AND r.branch_id=? ORDER BY r.recipe_name,r.id LIMIT '.$limit,[$context->tenantId,$context->productId,$context->branchId]);
    }


    public function batch(TenantContext $context,int $batchId): array
    {
        $this->authorize($context);
        $batch=Database::one('SELECT id,recipe_id,batch_code,batch_quantity,created_by,created_at FROM inventory_production_batches WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$batchId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$batch)throw new DomainException('Production batch not found in current scope.');
        $batch['lines']=Database::all('SELECT l.inventory_item_id,i.sku,i.name AS item_name,l.movement_type,l.quantity,l.unit_cost FROM inventory_production_batch_lines l JOIN inventory_items i ON i.id=l.inventory_item_id AND i.tenant_id=l.tenant_id AND i.product_id=l.product_id AND i.branch_id=l.branch_id WHERE l.batch_id=? AND l.tenant_id=? AND l.product_id=? AND l.branch_id=? ORDER BY l.id',[$batchId,$context->tenantId,$context->productId,$context->branchId]);
        return $batch;
    }

    public function produce(TenantContext $context,int $recipeId,mixed $batchQuantity,string $batchCode,string $idempotencyKey): array
    {
        $this->authorize($context);$batches=$this->decimal($batchQuantity);$batchCode=strtoupper(trim($batchCode));$idempotencyKey=trim($idempotencyKey);
        if((float)$batches<=0||(float)$batches>100000||!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,59}$/',$batchCode)||!preg_match('/^[A-Za-z0-9._:-]{8,100}$/',$idempotencyKey))throw new \InvalidArgumentException('Invalid production batch quantity, code or idempotency key.');
        $hash=hash('sha256',json_encode(['recipe_id'=>$recipeId,'batch_quantity'=>$batches,'batch_code'=>$batchCode],JSON_THROW_ON_ERROR));
        $pdo=Database::pdo();$ownsTransaction=!$pdo->inTransaction();if($ownsTransaction)$pdo->beginTransaction();
        try{
            $existing=Database::one('SELECT id,payload_hash FROM inventory_production_batches WHERE tenant_id=? AND product_id=? AND branch_id=? AND idempotency_key=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$idempotencyKey]);
            if($existing){
                if(!hash_equals((string)$existing['payload_hash'],$hash))throw new DomainException('Production idempotency key was reused with a different payload.');
                $result=['batch_id'=>(int)$existing['id'],'idempotent_replay'=>true];
                if($ownsTransaction)$pdo->commit();return $result;
            }
            $recipe=Database::one("SELECT id,recipe_code,recipe_name,output_item_id,output_quantity FROM inventory_production_recipes WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND is_active=1 FOR UPDATE",[$recipeId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$recipe)throw new DomainException('Production recipe not found in current scope.');
            $lines=Database::all('SELECT inventory_item_id,quantity_per_batch FROM inventory_production_recipe_lines WHERE recipe_id=? AND tenant_id=? AND product_id=? AND branch_id=? ORDER BY inventory_item_id FOR UPDATE',[$recipeId,$context->tenantId,$context->productId,$context->branchId]);
            if($lines===[])throw new DomainException('Production recipe has no components.');
            $outputId=(int)$recipe['output_item_id'];$quantities=[];
            foreach($lines as $line){$id=(int)$line['inventory_item_id'];if($id===$outputId)throw new DomainException('Production recipe cannot consume its own output item.');$quantities[$id]=(float)$line['quantity_per_batch']*(float)$batches;}
            ksort($quantities,SORT_NUMERIC);
            $itemIds=array_keys($quantities);$itemIds[]=$outputId;$itemIds=array_values(array_unique($itemIds));sort($itemIds,SORT_NUMERIC);
            $locked=[];
            foreach($itemIds as $itemId){
                $item=Database::one('SELECT id,quantity_on_hand,reserved_quantity,unit_cost FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND is_active=1 FOR UPDATE',[$itemId,$context->tenantId,$context->productId,$context->branchId]);
                if(!$item)throw new DomainException('A production inventory item is no longer active in this branch.');
                $locked[$itemId]=$item;
            }
            foreach($quantities as $itemId=>$required)if((float)$locked[$itemId]['quantity_on_hand']-(float)$locked[$itemId]['reserved_quantity']+0.000001<$required)throw new DomainException('Insufficient unreserved stock for production component #'.$itemId.'.');
            $batchId=Database::insert('INSERT INTO inventory_production_batches(tenant_id,product_id,branch_id,recipe_id,batch_code,batch_quantity,idempotency_key,payload_hash,created_by) VALUES(?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$recipeId,$batchCode,$batches,$idempotencyKey,$hash,$context->userId]);
            foreach($quantities as $itemId=>$required){
                $qty=number_format($required,3,'.','');$item=$locked[$itemId];
                Database::run('UPDATE inventory_items SET quantity_on_hand=quantity_on_hand-? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND quantity_on_hand-reserved_quantity>=?',[$qty,$itemId,$context->tenantId,$context->productId,$context->branchId,$qty]);
                Database::run('INSERT INTO inventory_movements(tenant_id,product_id,branch_id,item_id,movement_type,quantity_delta,unit_cost,reference_type,reference_id,note,actor_user_id) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$itemId,'consumption','-'.$qty,$item['unit_cost'],'production_batch',$batchId,'Production '.$batchCode.' component consumption',$context->userId]);
                Database::run('INSERT INTO inventory_production_batch_lines(tenant_id,product_id,branch_id,batch_id,inventory_item_id,movement_type,quantity,unit_cost) VALUES(?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$batchId,$itemId,'consumption',$qty,$item['unit_cost']]);
                (new InventoryService())->refreshIndustryProjection($context,(int)$itemId,number_format((float)$item['quantity_on_hand']-(float)$qty,3,'.',''));
            }
            $outputQuantity=number_format((float)$recipe['output_quantity']*(float)$batches,3,'.','');$output=$locked[$outputId];
            Database::run('UPDATE inventory_items SET quantity_on_hand=quantity_on_hand+? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$outputQuantity,$outputId,$context->tenantId,$context->productId,$context->branchId]);
            Database::run('INSERT INTO inventory_movements(tenant_id,product_id,branch_id,item_id,movement_type,quantity_delta,unit_cost,reference_type,reference_id,note,actor_user_id) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$outputId,'production',$outputQuantity,$output['unit_cost'],'production_batch',$batchId,'Production '.$batchCode.' finished output',$context->userId]);
            Database::run('INSERT INTO inventory_production_batch_lines(tenant_id,product_id,branch_id,batch_id,inventory_item_id,movement_type,quantity,unit_cost) VALUES(?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$batchId,$outputId,'production',$outputQuantity,$output['unit_cost']]);
            (new InventoryService())->refreshIndustryProjection($context,$outputId,number_format((float)$output['quantity_on_hand']+(float)$outputQuantity,3,'.',''));
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'inventory.production.completed','inventory_production_batch',$batchId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'recipe_id'=>$recipeId,'batch_code'=>$batchCode,'batch_quantity'=>$batches,'output_item_id'=>$outputId,'output_quantity'=>$outputQuantity,'component_count'=>count($quantities)],JSON_THROW_ON_ERROR)]);
            if($ownsTransaction)$pdo->commit();return ['batch_id'=>$batchId,'idempotent_replay'=>false,'output_item_id'=>$outputId,'output_quantity'=>$outputQuantity,'components_consumed'=>count($quantities)];
        }catch(Throwable $error){if($ownsTransaction&&$pdo->inTransaction())$pdo->rollBack();throw $error;}
    }

    private function authorize(TenantContext $context): void
    {
        (new ModuleAccessService())->requirePermission($context,'inventory-ledger','inventory.manage');
    }

    private function decimal(mixed $value): string
    {
        if(!is_scalar($value)||!preg_match('/^\d{1,9}(?:\.\d{1,3})?$/',trim((string)$value)))throw new \InvalidArgumentException('Invalid production decimal quantity.');
        return number_format((float)$value,3,'.','');
    }
}
