<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

/**
 * Transactional inventory operations layered over the immutable movement ledger.
 * quantity_on_hand and reserved_quantity are locked projections; movements remain
 * the audit source for every physical stock change.
 */
final class InventoryEngineService
{
    public function warehouses(TenantContext $context): array
    {
        $this->authorize($context, 'inventory.view');
        return Database::all(
            'SELECT id,branch_id,code,name,is_default,is_active FROM inventory_warehouses
             WHERE tenant_id=? AND product_id=? AND branch_id=? ORDER BY is_default DESC,name,id',
            [$context->tenantId,$context->productId,$context->branchId]
        );
    }

    public function createWarehouse(TenantContext $context, array $input): int
    {
        $this->authorize($context, 'inventory.manage');
        $code=strtolower(trim((string)($input['code']??'')));
        $name=trim((string)($input['name']??''));
        if(!preg_match('/^[a-z0-9][a-z0-9_-]{1,38}$/',$code)||$name===''||mb_strlen($name)>120) {
            throw new \InvalidArgumentException('Invalid warehouse code or name.');
        }
        return Database::insert(
            'INSERT INTO inventory_warehouses(tenant_id,product_id,branch_id,code,name,created_by)
             VALUES(?,?,?,?,?,?)',
            [$context->tenantId,$context->productId,$context->branchId,$code,$name,$context->userId]
        );
    }

    public function expireDueReservations(TenantContext $context,int $limit=100): int
    {
        $this->authorize($context,'inventory.manage');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            $expired=$this->expireDueReservationsInTransaction($context,$limit);
            $pdo->commit();
            return $expired;
        } catch (\Throwable $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $e;
        }
    }

    private function expireDueReservationsInTransaction(TenantContext $context,int $limit=100): int
    {
        $limit=max(1,min(500,$limit));
        $rows=Database::all("SELECT id FROM inventory_reservations
            WHERE tenant_id=? AND product_id=? AND branch_id=? AND status='reserved'
              AND expires_at IS NOT NULL AND expires_at<=NOW()
            ORDER BY id LIMIT ".$limit." FOR UPDATE",[$context->tenantId,$context->productId,$context->branchId]);
        $expired=0;
        foreach($rows as $row) {
            $reservationId=(int)$row['id'];
            $lines=Database::all('SELECT item_id,quantity FROM inventory_reservation_lines WHERE reservation_id=? ORDER BY item_id',[$reservationId]);
            foreach($lines as $line) {
                $item=Database::one('SELECT id,reserved_quantity FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[(int)$line['item_id'],$context->tenantId,$context->productId,$context->branchId]);
                if(!$item||(float)$item['reserved_quantity']+0.000001<(float)$line['quantity'])throw new \DomainException('Expired reservation stock projection is inconsistent.');
                Database::run('UPDATE inventory_items SET reserved_quantity=reserved_quantity-? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$line['quantity'],(int)$line['item_id'],$context->tenantId,$context->productId,$context->branchId]);
            }
            Database::run("UPDATE inventory_reservations SET status='expired' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='reserved'",[$reservationId,$context->tenantId,$context->productId,$context->branchId]);
            $this->audit($context,'inventory.reservation.expired','inventory_reservation',$reservationId,[]);
            $expired++;
        }
        return $expired;
    }

    /** @param array<int,array{item_id:int,quantity:mixed}> $lines */
    public function reserve(TenantContext $context,int $warehouseId,string $referenceType,int $referenceId,string $key,array $lines,?string $expiresAt=null,string $note=''): int
    {
        $this->authorize($context,'inventory.manage');
        $this->validateReference($referenceType,$referenceId,$key,$lines);
        $normalized=$this->normalizeLines($lines);
        $expiry=$expiresAt===null?null:$this->dateTime($expiresAt);
        $normalizedNote=mb_substr(trim($note),0,255);
        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            $warehouse=$this->warehouse($context,$warehouseId);
            $this->expireDueReservationsInTransaction($context,100);
            $existing=Database::one('SELECT id,branch_id,warehouse_id,reference_type,reference_id,status,expires_at,note FROM inventory_reservations WHERE tenant_id=? AND product_id=? AND idempotency_key=? FOR UPDATE',[$context->tenantId,$context->productId,$key]);
            if($existing){
                $saved=[];
                foreach(Database::all('SELECT item_id,quantity FROM inventory_reservation_lines WHERE reservation_id=? ORDER BY item_id',[(int)$existing['id']]) as $line)$saved[(int)$line['item_id']]=number_format((float)$line['quantity'],3,'.','');
                $existingExpiry=$existing['expires_at']===null?null:(string)$existing['expires_at'];
                $existingNote=trim((string)($existing['note']??''));
                $mismatches=[];
                if((int)$existing['branch_id']!==$context->branchId)$mismatches[]='branch';
                if((int)$existing['warehouse_id']!==$warehouseId)$mismatches[]='warehouse';
                if((string)$existing['reference_type']!==$referenceType)$mismatches[]='reference_type';
                if((int)$existing['reference_id']!==$referenceId)$mismatches[]='reference_id';
                if($existingExpiry!==$expiry)$mismatches[]='expires_at';
                if($existingNote!==$normalizedNote)$mismatches[]='note';
                if($saved!==$normalized)$mismatches[]='lines';
                if($mismatches!==[])throw new \DomainException('Reservation idempotency key was reused with different content or finalized.');
                // Same key and identical payload replays the original reservation, even after finalization.
                $pdo->commit();return (int)$existing['id'];
            }
            $id=Database::insert(
                'INSERT INTO inventory_reservations(tenant_id,product_id,branch_id,warehouse_id,reference_type,reference_id,idempotency_key,expires_at,note,actor_user_id)
                 VALUES(?,?,?,?,?,?,?,?,?,?)',
                [$context->tenantId,$context->productId,$context->branchId,$warehouseId,$referenceType,$referenceId,$key,$expiry,$normalizedNote,$context->userId]
            );
            foreach($normalized as $itemId=>$quantity){
                $item=$this->lockItem($context,$itemId,$warehouseId);
                $available=(float)$item['quantity_on_hand']-(float)$item['reserved_quantity'];
                if($available+0.000001<(float)$quantity)throw new \DomainException('Insufficient available stock for reservation.');
                Database::run('UPDATE inventory_items SET reserved_quantity=reserved_quantity+? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$quantity,$itemId,$context->tenantId,$context->productId,$context->branchId]);
                Database::run('INSERT INTO inventory_reservation_lines(reservation_id,item_id,quantity) VALUES(?,?,?)',[$id,$itemId,$quantity]);
            }
            $this->audit($context,'inventory.reservation.created','inventory_reservation',$id,['warehouse_id'=>$warehouseId,'line_count'=>count($normalized)]);
            $pdo->commit();return $id;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function releaseReservation(TenantContext $context,int $reservationId,string $reason=''): void
    {
        $this->authorize($context,'inventory.manage');
        $this->finishReservation($context,$reservationId,'released',mb_substr(trim($reason),0,255));
    }

    public function consumeReservation(TenantContext $context,int $reservationId,string $reason=''): void
    {
        $this->authorize($context,'inventory.manage');
        $this->finishReservation($context,$reservationId,'consumed',mb_substr(trim($reason),0,255));
    }

    /** @param array<int,array{item_id:int,quantity:mixed}> $lines */
    public function createTransfer(TenantContext $context,int $toBranchId,int $fromWarehouseId,int $toWarehouseId,string $code,string $key,array $lines,string $note=''): int
    {
        $this->authorize($context,'inventory.manage');
        if($toBranchId<0||$toBranchId===$context->branchId||!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,59}$/',strtoupper($code))||trim($key)===''||strlen($key)>100)throw new \InvalidArgumentException('Invalid inventory transfer details.');
        $normalized=$this->normalizeLines($lines);
        if($toBranchId>0&&!Database::scalar("SELECT id FROM branches WHERE id=? AND tenant_id=? AND status='active'",[$toBranchId,$context->tenantId]))throw new \DomainException('Destination branch is not active in this tenant.');
        $membership=Database::one("SELECT branch_scope_mode FROM tenant_memberships WHERE id=? AND tenant_id=? AND user_id=? AND status='active'",[$context->membershipId,$context->tenantId,$context->userId]);
        if(!$membership)throw new \DomainException('Active tenant membership required for transfer.');
        if($membership['branch_scope_mode']==='selected'&&($toBranchId===0||!Database::scalar('SELECT id FROM membership_branch_scopes WHERE membership_id=? AND branch_id=?',[$context->membershipId,$toBranchId])))throw new \DomainException('Destination branch is outside the current membership scope.');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $from=$this->warehouse($context,$fromWarehouseId);
            $to=Database::one('SELECT id,branch_id FROM inventory_warehouses WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND is_active=1 FOR UPDATE',[$toWarehouseId,$context->tenantId,$context->productId,$toBranchId]);
            if(!$to)throw new \DomainException('Destination warehouse is outside this tenant, product or branch.');
            if(!preg_match('/^[A-Za-z0-9._:-]{8,100}$/',$key))throw new \InvalidArgumentException('Invalid transfer idempotency key.');
            $existing=Database::one('SELECT * FROM inventory_transfers WHERE tenant_id=? AND product_id=? AND idempotency_key=? FOR UPDATE',[$context->tenantId,$context->productId,$key]);
            if($existing){
                $saved=[];
                foreach(Database::all('SELECT item_id,quantity FROM inventory_transfer_lines WHERE transfer_id=? ORDER BY item_id',[(int)$existing['id']]) as $line)$saved[(int)$line['item_id']]=number_format((float)$line['quantity'],3,'.','');
                if((int)$existing['from_branch_id']!==$context->branchId||(int)$existing['to_branch_id']!==$toBranchId||(int)$existing['from_warehouse_id']!==$fromWarehouseId||(int)$existing['to_warehouse_id']!==$toWarehouseId||$existing['code']!==strtoupper($code)||$saved!==$normalized)throw new \DomainException('Transfer idempotency key was reused with different content.');
                $pdo->commit();return (int)$existing['id'];
            }
            $id=Database::insert(
                'INSERT INTO inventory_transfers(tenant_id,product_id,from_branch_id,to_branch_id,from_warehouse_id,to_warehouse_id,code,idempotency_key,note,actor_user_id)
                 VALUES(?,?,?,?,?,?,?,?,?,?)',
                [$context->tenantId,$context->productId,(int)$from['branch_id'],$toBranchId,$fromWarehouseId,$toWarehouseId,strtoupper($code),$key,mb_substr(trim($note),0,255),$context->userId]
            );
            foreach($normalized as $itemId=>$quantity){
                $item=$this->lockItem($context,$itemId,$fromWarehouseId);
                Database::run('INSERT INTO inventory_transfer_lines(transfer_id,item_id,quantity,unit_cost) VALUES(?,?,?,?)',[$id,$itemId,$quantity,$item['unit_cost']]);
            }
            $this->audit($context,'inventory.transfer.created','inventory_transfer',$id,['to_branch_id'=>$toBranchId,'line_count'=>count($normalized)]);
            $pdo->commit();return $id;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function shipTransfer(TenantContext $context,int $transferId): void
    {
        $this->authorize($context,'inventory.manage');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $transfer=$this->transferForSource($context,$transferId);
            if($transfer['status']!=='draft')throw new \DomainException('Only draft transfers can be shipped.');
            $lines=Database::all('SELECT item_id,quantity,unit_cost FROM inventory_transfer_lines WHERE transfer_id=? ORDER BY item_id',[$transferId]);
            foreach($lines as $line){
                $item=$this->lockItem($context,(int)$line['item_id'],(int)$transfer['from_warehouse_id']);
                $available=(float)$item['quantity_on_hand']-(float)$item['reserved_quantity'];
                if($available+0.000001<(float)$line['quantity'])throw new \DomainException('Insufficient available stock to ship transfer.');
                Database::run('UPDATE inventory_items SET quantity_on_hand=quantity_on_hand-? WHERE id=?',[$line['quantity'],$line['item_id']]);
                $this->movement($context,(int)$line['item_id'],'transfer_out','-'.$line['quantity'],$line['unit_cost'],'inventory_transfer',$transferId);
            }
            Database::run("UPDATE inventory_transfers SET status='shipped',shipped_at=NOW() WHERE id=?",[$transferId]);
            $this->audit($context,'inventory.transfer.shipped','inventory_transfer',$transferId,[]);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function receiveTransfer(TenantContext $context,int $transferId): void
    {
        $this->authorize($context,'inventory.manage');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $transfer=Database::one("SELECT * FROM inventory_transfers WHERE id=? AND tenant_id=? AND product_id=? AND to_branch_id=? FOR UPDATE",[$transferId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$transfer||$transfer['status']!=='shipped')throw new \DomainException('Shipped transfer not found in the receiving branch.');
            $lines=Database::all('SELECT l.quantity,l.unit_cost,i.sku,i.name,i.unit,i.reorder_level FROM inventory_transfer_lines l JOIN inventory_items i ON i.id=l.item_id WHERE l.transfer_id=? ORDER BY l.item_id',[$transferId]);
            foreach($lines as $line){
                $target=Database::one('SELECT id FROM inventory_items WHERE tenant_id=? AND product_id=? AND branch_id=? AND warehouse_id=? AND sku=? AND is_active=1 FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,(int)$transfer['to_warehouse_id'],$line['sku']]);
                if(!$target){
                    (new QuotaService())->assertCanCreate($context,'inventory_items');
                    $newId=Database::insert('INSERT INTO inventory_items(tenant_id,product_id,branch_id,warehouse_id,sku,name,unit,reorder_level,unit_cost,created_by) VALUES(?,?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,(int)$transfer['to_warehouse_id'],$line['sku'],$line['name'],$line['unit'],$line['reorder_level'],$line['unit_cost'],$context->userId]);
                    $target=['id'=>$newId];
                }
                Database::run('UPDATE inventory_items SET quantity_on_hand=quantity_on_hand+?,unit_cost=? WHERE id=?',[$line['quantity'],$line['unit_cost'],$target['id']]);
                $this->movement($context,(int)$target['id'],'transfer_in',$line['quantity'],$line['unit_cost'],'inventory_transfer',$transferId);
            }
            Database::run("UPDATE inventory_transfers SET status='received',received_at=NOW() WHERE id=?",[$transferId]);
            $this->audit($context,'inventory.transfer.received','inventory_transfer',$transferId,[]);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function setUnitConversion(TenantContext $context,int $itemId,string $fromUnit,string $toUnit,mixed $factor): void
    {
        $this->authorize($context,'inventory.manage');
        $fromUnit=trim($fromUnit);$toUnit=trim($toUnit);
        if(!preg_match('/^[A-Za-z][A-Za-z0-9._-]{0,23}$/',$fromUnit)||!preg_match('/^[A-Za-z][A-Za-z0-9._-]{0,23}$/',$toUnit)||$fromUnit===$toUnit||!is_scalar($factor)||!preg_match('/^\d{1,10}(?:\.\d{1,8})?$/',(string)$factor)||(float)$factor<=0)throw new \InvalidArgumentException('Invalid unit conversion.');
        $item=Database::one('SELECT id FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND is_active=1 FOR UPDATE',[$itemId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$item)throw new \DomainException('Inventory item not found in current scope.');
        Database::run('INSERT INTO inventory_unit_conversions(tenant_id,product_id,item_id,from_unit,to_unit,factor) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE factor=VALUES(factor)',[$context->tenantId,$context->productId,$itemId,$fromUnit,$toUnit,(string)$factor]);
        $this->audit($context,'inventory.unit_conversion.updated','inventory_item',$itemId,['from'=>$fromUnit,'to'=>$toUnit,'factor'=>(string)$factor]);
    }

    public function convertQuantity(TenantContext $context,int $itemId,string $fromUnit,string $toUnit,mixed $quantity): array
    {
        $this->authorize($context,'inventory.view');
        if(!is_scalar($quantity)||!preg_match('/^\d{1,11}(?:\.\d{1,6})?$/',(string)$quantity)||(float)$quantity<0)throw new \InvalidArgumentException('Invalid conversion quantity.');
        $item=Database::one('SELECT id FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND is_active=1',[$itemId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$item)throw new \DomainException('Inventory item not found in current scope.');
        if($fromUnit===$toUnit)return ['quantity'=>(string)$quantity,'from_unit'=>$fromUnit,'to_unit'=>$toUnit];
        $conversion=Database::one('SELECT factor FROM inventory_unit_conversions WHERE item_id=? AND tenant_id=? AND product_id=? AND from_unit=? AND to_unit=?',[$itemId,$context->tenantId,$context->productId,$fromUnit,$toUnit]);
        $factor=$conversion?(float)$conversion['factor']:0.0;
        if($factor<=0){
            $reverse=Database::one('SELECT factor FROM inventory_unit_conversions WHERE item_id=? AND tenant_id=? AND product_id=? AND from_unit=? AND to_unit=?',[$itemId,$context->tenantId,$context->productId,$toUnit,$fromUnit]);
            if(!$reverse)throw new \DomainException('No conversion is defined for these units.');
            $factor=1/(float)$reverse['factor'];
        }
        return ['quantity'=>number_format((float)$quantity*$factor,6,'.',''),'from_unit'=>$fromUnit,'to_unit'=>$toUnit,'factor'=>number_format($factor,8,'.','')];
    }

    public function createSupplier(TenantContext $context,array $input): int
    {
        $this->authorize($context,'inventory.manage');
        $name=trim((string)($input['name']??''));$phone=trim((string)($input['phone']??''));$email=trim((string)($input['email']??''));
        if($name===''||mb_strlen($name)>160||mb_strlen($phone)>30||mb_strlen($email)>190||($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)))throw new \InvalidArgumentException('Invalid supplier details.');
        return Database::insert('INSERT INTO inventory_suppliers(tenant_id,product_id,name,phone,email) VALUES(?,?,?,?,?)',[$context->tenantId,$context->productId,$name,$phone,$email]);
    }

    public function suppliers(TenantContext $context): array
    {
        $this->authorize($context,'inventory.view');
        return Database::all('SELECT id,name,phone,email,is_active,created_at FROM inventory_suppliers WHERE tenant_id=? AND product_id=? AND is_active=1 ORDER BY name,id',[$context->tenantId,$context->productId]);
    }

    /** @param array<int,array{item_id:int,quantity:mixed,unit_cost:mixed}> $lines */
    public function createPurchaseReceipt(TenantContext $context,int $warehouseId,?int $supplierId,string $code,string $key,array $lines,string $note=''): int
    {
        $this->authorize($context,'inventory.manage');
        if(!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,59}$/',strtoupper($code))||!preg_match('/^[A-Za-z0-9._:-]{8,100}$/',$key)||$lines===[])throw new \InvalidArgumentException('Invalid purchase receipt details.');
        $normalized=[];
        foreach($lines as $line){
            if(!is_array($line))throw new \InvalidArgumentException('Invalid purchase line.');
            $itemId=(int)($line['item_id']??0);$quantity=$line['quantity']??null;$cost=$line['unit_cost']??null;
            if($itemId<1||!is_scalar($quantity)||!preg_match('/^\d{1,11}(?:\.\d{1,3})?$/',(string)$quantity)||(float)$quantity<=0||!is_scalar($cost)||!preg_match('/^\d{1,11}(?:\.\d{1,2})?$/',(string)$cost)||(float)$cost<0)throw new \InvalidArgumentException('Purchase quantities and costs must be non-negative valid decimals.');
            $normalized[$itemId]=['quantity'=>number_format((float)($normalized[$itemId]['quantity']??0)+(float)$quantity,3,'.',''),'cost'=>number_format((float)$cost,2,'.','')];
        }
        ksort($normalized,SORT_NUMERIC);
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $this->warehouse($context,$warehouseId);
            if($supplierId!==null&&!Database::scalar('SELECT id FROM inventory_suppliers WHERE id=? AND tenant_id=? AND product_id=? AND is_active=1 FOR UPDATE',[$supplierId,$context->tenantId,$context->productId]))throw new \DomainException('Supplier not found in current product scope.');
            $existing=Database::one('SELECT * FROM inventory_purchase_receipts WHERE tenant_id=? AND product_id=? AND idempotency_key=? FOR UPDATE',[$context->tenantId,$context->productId,$key]);
            if($existing){
                $saved=[];
                foreach(Database::all('SELECT item_id,quantity,unit_cost FROM inventory_purchase_lines WHERE receipt_id=? ORDER BY item_id',[(int)$existing['id']]) as $line)$saved[(int)$line['item_id']]=['quantity'=>number_format((float)$line['quantity'],3,'.',''),'cost'=>number_format((float)$line['unit_cost'],2,'.','')];
                if((int)$existing['branch_id']!==$context->branchId||(int)$existing['warehouse_id']!==$warehouseId||(int)($existing['supplier_id']??0)!==(int)($supplierId??0)||$existing['code']!==strtoupper($code)||$saved!==$normalized)throw new \DomainException('Purchase receipt idempotency key was reused with different content.');
                $pdo->commit();return (int)$existing['id'];
            }
            $id=Database::insert('INSERT INTO inventory_purchase_receipts(tenant_id,product_id,branch_id,warehouse_id,supplier_id,code,idempotency_key,note,actor_user_id) VALUES(?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$warehouseId,$supplierId,strtoupper($code),$key,mb_substr(trim($note),0,255),$context->userId]);
            foreach($normalized as $itemId=>$line){$this->lockItem($context,(int)$itemId,$warehouseId);Database::run('INSERT INTO inventory_purchase_lines(receipt_id,item_id,quantity,unit_cost) VALUES(?,?,?,?)',[$id,$itemId,$line['quantity'],$line['cost']]);}
            $this->audit($context,'inventory.purchase.draft_created','inventory_purchase_receipt',$id,['line_count'=>count($normalized)]);
            $pdo->commit();return $id;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function receivePurchaseReceipt(TenantContext $context,int $receiptId): void
    {
        $this->authorize($context,'inventory.manage');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $receipt=Database::one("SELECT * FROM inventory_purchase_receipts WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE",[$receiptId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$receipt||$receipt['status']!=='draft')throw new \DomainException('Draft purchase receipt not found in current scope.');
            $lines=Database::all('SELECT item_id,quantity,unit_cost FROM inventory_purchase_lines WHERE receipt_id=? ORDER BY item_id',[$receiptId]);
            foreach($lines as $line){
                $item=$this->lockItem($context,(int)$line['item_id'],(int)$receipt['warehouse_id']);
                Database::run('UPDATE inventory_items SET quantity_on_hand=quantity_on_hand+? WHERE id=?',[$line['quantity'],$line['item_id']]);
                $this->movement($context,(int)$line['item_id'],'purchase',$line['quantity'],$line['unit_cost'],'inventory_purchase_receipt',$receiptId);
            }
            Database::run("UPDATE inventory_purchase_receipts SET status='received',received_at=NOW() WHERE id=?",[$receiptId]);
            $this->audit($context,'inventory.purchase.received','inventory_purchase_receipt',$receiptId,['line_count'=>count($lines)]);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function cancelPurchaseReceipt(TenantContext $context,int $receiptId): void
    {
        $this->authorize($context,'inventory.manage');
        $changed=Database::run("UPDATE inventory_purchase_receipts SET status='canceled' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='draft'",[$receiptId,$context->tenantId,$context->productId,$context->branchId])->rowCount();
        if($changed!==1)throw new \DomainException('Only a draft purchase receipt in current scope can be canceled.');
        $this->audit($context,'inventory.purchase.canceled','inventory_purchase_receipt',$receiptId,[]);
    }

    /** Create an idempotent draft for a customer return (stock in) or supplier return (stock out). */
    public function createReturn(TenantContext $context,int $warehouseId,string $returnType,string $code,string $key,array $lines,string $note=''): int
    {
        $this->authorize($context,'inventory.manage');
        $returnType=strtolower(trim($returnType));$code=strtoupper(trim($code));$key=trim($key);
        if(!in_array($returnType,['customer_return','supplier_return'],true)||!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,59}$/',$code)||!preg_match('/^[A-Za-z0-9._:-]{8,100}$/',$key)||!is_array($lines)||$lines===[]||count($lines)>100)throw new \InvalidArgumentException('Invalid inventory return type, code, idempotency key or lines.');
        $normalized=[];
        foreach($lines as $line){
            if(!is_array($line))throw new \InvalidArgumentException('Invalid inventory return line.');
            $itemId=(int)($line['item_id']??0);$quantity=$line['quantity']??null;
            if($itemId<1||!is_scalar($quantity)||!preg_match('/^\d{1,11}(?:\.\d{1,3})?$/',(string)$quantity)||(float)$quantity<=0)throw new \InvalidArgumentException('Return quantities must be positive decimals.');
            $normalized[$itemId]=number_format((float)($normalized[$itemId]??0)+(float)$quantity,3,'.','');
        }
        ksort($normalized,SORT_NUMERIC);
        $hash=hash('sha256',json_encode(['warehouse_id'=>$warehouseId,'return_type'=>$returnType,'code'=>$code,'lines'=>$normalized],JSON_THROW_ON_ERROR));
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $this->warehouse($context,$warehouseId);
            $existing=Database::one('SELECT id,payload_hash FROM inventory_returns WHERE tenant_id=? AND product_id=? AND branch_id=? AND idempotency_key=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$key]);
            if($existing){
                if(!hash_equals((string)$existing['payload_hash'],$hash))throw new \DomainException('Inventory return idempotency key was reused with different content.');
                $pdo->commit();return (int)$existing['id'];
            }
            foreach(array_keys($normalized) as $itemId)$this->lockItem($context,(int)$itemId,$warehouseId);
            $id=Database::insert('INSERT INTO inventory_returns(tenant_id,product_id,branch_id,warehouse_id,return_type,code,idempotency_key,payload_hash,note,actor_user_id) VALUES(?,?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$warehouseId,$returnType,$code,$key,$hash,mb_substr(trim($note),0,255),$context->userId]);
            foreach($normalized as $itemId=>$quantity)Database::run('INSERT INTO inventory_return_lines(return_id,item_id,quantity) VALUES(?,?,?)',[$id,$itemId,$quantity]);
            $this->audit($context,'inventory.return.draft.created','inventory_return',$id,['return_type'=>$returnType,'line_count'=>count($normalized)]);
            $pdo->commit();return $id;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function postReturn(TenantContext $context,int $returnId): void
    {
        $this->authorize($context,'inventory.manage');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $return=Database::one('SELECT * FROM inventory_returns WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$returnId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$return||$return['status']!=='draft')throw new \DomainException('Draft inventory return not found in current scope.');
            $lines=Database::all('SELECT item_id,quantity FROM inventory_return_lines WHERE return_id=? ORDER BY item_id FOR UPDATE',[$returnId]);
            if($lines===[])throw new \DomainException('Inventory return has no lines.');
            foreach($lines as $line){
                $item=$this->lockItem($context,(int)$line['item_id'],(int)$return['warehouse_id']);
                $quantity=(float)$line['quantity'];$before=(float)$item['quantity_on_hand'];
                if($return['return_type']==='supplier_return'&&$before-(float)$item['reserved_quantity']+0.000001<$quantity)throw new \DomainException('Supplier return exceeds unreserved available stock for item #'.(int)$line['item_id'].'.');
                $incoming=$return['return_type']==='customer_return';
                $delta=number_format($incoming?$quantity:-$quantity,3,'.','');
                $after=$before+(float)$delta;
                Database::run('UPDATE inventory_items SET quantity_on_hand=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$after,(int)$line['item_id'],$context->tenantId,$context->productId,$context->branchId]);
                $this->movement($context,(int)$line['item_id'],$incoming?'return':'purchase_return',$delta,(string)$item['unit_cost'],'inventory_return',$returnId,'Inventory '.str_replace('_',' ',$return['return_type']).' '.$return['code']);
                (new InventoryService())->refreshIndustryProjection($context,(int)$line['item_id'],number_format($after,3,'.',''));
            }
            Database::run("UPDATE inventory_returns SET status='posted',posted_at=NOW() WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?",[$returnId,$context->tenantId,$context->productId,$context->branchId]);
            $this->audit($context,'inventory.return.posted','inventory_return',$returnId,['return_type'=>$return['return_type'],'line_count'=>count($lines)]);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function cancelReturn(TenantContext $context,int $returnId): void
    {
        $this->authorize($context,'inventory.manage');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $return=Database::one('SELECT id,status FROM inventory_returns WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$returnId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$return||$return['status']!=='draft')throw new \DomainException('Only a draft inventory return in current scope can be canceled.');
            Database::run("UPDATE inventory_returns SET status='canceled' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?",[$returnId,$context->tenantId,$context->productId,$context->branchId]);
            $this->audit($context,'inventory.return.canceled','inventory_return',$returnId,[]);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function returns(TenantContext $context,int $limit=50): array
    {
        $this->authorize($context,'inventory.view');$limit=max(1,min(100,$limit));
        return Database::all('SELECT id,warehouse_id,return_type,code,status,note,posted_at,created_at FROM inventory_returns WHERE tenant_id=? AND product_id=? AND branch_id=? ORDER BY id DESC LIMIT '.$limit,[$context->tenantId,$context->productId,$context->branchId]);
    }

    public function transfers(TenantContext $context,int $limit=50): array
    {
        $this->authorize($context,'inventory.view');$limit=max(1,min(100,$limit));
        return Database::all('SELECT id,from_branch_id,to_branch_id,code,status,shipped_at,received_at,created_at FROM inventory_transfers WHERE tenant_id=? AND product_id=? AND (from_branch_id=? OR to_branch_id=?) ORDER BY id DESC LIMIT '.$limit,[$context->tenantId,$context->productId,$context->branchId,$context->branchId]);
    }

    private function finishReservation(TenantContext $context,int $id,string $status,string $reason): void
    {
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $reservation=Database::one('SELECT * FROM inventory_reservations WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$id,$context->tenantId,$context->productId,$context->branchId]);
            if(!$reservation)throw new \DomainException('Reservation not found in current scope.');
            if($reservation['status']===$status){$pdo->commit();return;}
            if($reservation['status']!== 'reserved')throw new \DomainException('Reservation has already been finalized.');
            $lines=Database::all('SELECT item_id,quantity FROM inventory_reservation_lines WHERE reservation_id=? ORDER BY item_id',[$id]);
            foreach($lines as $line){
                $item=Database::one('SELECT id,quantity_on_hand,reserved_quantity FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$line['item_id'],$context->tenantId,$context->productId,$context->branchId]);
                if(!$item||(float)$item['reserved_quantity']+0.000001<(float)$line['quantity'])throw new \DomainException('Reserved stock projection is inconsistent.');
                if($status==='consumed'&&(float)$item['quantity_on_hand']+0.000001<(float)$line['quantity'])throw new \DomainException('Reserved stock is no longer physically available.');
                $sql=$status==='consumed'?'UPDATE inventory_items SET reserved_quantity=reserved_quantity-?,quantity_on_hand=quantity_on_hand-? WHERE id=?':'UPDATE inventory_items SET reserved_quantity=reserved_quantity-? WHERE id=?';
                $params=$status==='consumed'?[$line['quantity'],$line['quantity'],$line['item_id']]:[$line['quantity'],$line['item_id']];
                Database::run($sql,$params);
                if($status==='consumed')$this->movement($context,(int)$line['item_id'],'consumption','-'.$line['quantity'],(string)$item['quantity_on_hand'],'inventory_reservation',$id);
            }
            Database::run('UPDATE inventory_reservations SET status=? WHERE id=?',[$status,$id]);
            $this->audit($context,'inventory.reservation.'.$status,'inventory_reservation',$id,['reason'=>$reason]);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    private function warehouse(TenantContext $context,int $id): array
    {
        $row=Database::one('SELECT id,branch_id FROM inventory_warehouses WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND is_active=1 FOR UPDATE',[$id,$context->tenantId,$context->productId,$context->branchId]);
        if(!$row)throw new \DomainException('Warehouse not found in current tenant, product and branch.');
        return $row;
    }
    private function lockItem(TenantContext $context,int $id,int $warehouseId): array
    {
        $row=Database::one('SELECT id,quantity_on_hand,reserved_quantity,unit_cost FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND warehouse_id=? AND is_active=1 FOR UPDATE',[$id,$context->tenantId,$context->productId,$context->branchId,$warehouseId]);
        if(!$row)throw new \DomainException('Inventory item not found in the selected warehouse scope.');
        return $row;
    }
    private function transferForSource(TenantContext $context,int $id): array
    {
        $row=Database::one('SELECT * FROM inventory_transfers WHERE id=? AND tenant_id=? AND product_id=? AND from_branch_id=? FOR UPDATE',[$id,$context->tenantId,$context->productId,$context->branchId]);
        if(!$row)throw new \DomainException('Transfer not found in sending branch.');
        return $row;
    }
    private function movement(TenantContext $context,int $itemId,string $type,string $delta,string $cost,string $ref,int $refId,string $note=''): void
    {
        Database::run('INSERT INTO inventory_movements(tenant_id,product_id,branch_id,item_id,movement_type,quantity_delta,unit_cost,reference_type,reference_id,note,actor_user_id) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$itemId,$type,$delta,$cost,$ref,$refId,mb_substr(trim($note),0,255),$context->userId]);
    }
    private function audit(TenantContext $context,string $event,string $subject,int $id,array $payload): void
    {
        Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,$event,$subject,$id,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId]+$payload,JSON_THROW_ON_ERROR)]);
    }
    private function authorize(TenantContext $context,string $permission): void {(new ModuleAccessService())->requirePermission($context,'inventory-ledger',$permission);}
    private function validateReference(string $type,int $id,string $key,array $lines): void
    {
        if(!preg_match('/^[a-z][a-z0-9._-]{1,39}$/',$type)||$id<1||!preg_match('/^[A-Za-z0-9._:-]{8,100}$/',$key)||$lines===[])throw new \InvalidArgumentException('Invalid inventory reservation reference, idempotency key or lines.');
    }
    private function normalizeLines(array $lines): array
    {
        $result=[];
        foreach($lines as $line){if(!is_array($line))throw new \InvalidArgumentException('Invalid inventory line.');$id=(int)($line['item_id']??0);$q=$line['quantity']??null;if($id<1||!is_scalar($q)||!preg_match('/^\d{1,11}(?:\.\d{1,3})?$/',(string)$q)||(float)$q<=0)throw new \InvalidArgumentException('Inventory line quantity must be positive.');$result[$id]=number_format((float)($result[$id]??0)+(float)$q,3,'.','');}
        return $result;
    }
    private function dateTime(string $value): string
    {
        try{$date=new \DateTimeImmutable($value);}catch(\Throwable){throw new \InvalidArgumentException('Invalid reservation expiry date.');}
        if($date<=new \DateTimeImmutable())throw new \InvalidArgumentException('Reservation expiry must be in the future.');
        return $date->format('Y-m-d H:i:s');
    }
}
