<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

final class CustomerCRMService
{
    public function create(TenantContext $context,array $input): int
    {
        $this->authorize($context,'customers.manage');
        $name=trim((string)($input['display_name']??''));$phone=trim((string)($input['phone']??''));$email=strtolower(trim((string)($input['email']??'')));
        if($name===''||mb_strlen($name)>160||mb_strlen($phone)>24||mb_strlen($email)>190||($phone===''&&$email==='')||($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)))throw new \InvalidArgumentException('Customer name and at least one valid contact method are required.');
        return Database::insert('INSERT INTO customer_profiles(tenant_id,product_id,branch_id,display_name,phone,email,created_by) VALUES(?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$name,$phone,$email,$context->userId]);
    }

    public function list(TenantContext $context,int $limit=50,string $search=''): array
    {
        $this->authorize($context,'customers.view');$limit=max(1,min(100,$limit));$search=trim($search);
        if(mb_strlen($search)>100)throw new \InvalidArgumentException('Customer search is too long.');
        $sql='SELECT id,display_name,phone,email,status,created_at FROM customer_profiles WHERE tenant_id=? AND product_id=? AND branch_id=?';
        $params=[$context->tenantId,$context->productId,$context->branchId];
        if($search!==''){$sql.=' AND (display_name LIKE ? OR phone LIKE ? OR email LIKE ?)';$like='%'.$search.'%';array_push($params,$like,$like,$like);}
        $sql.=' ORDER BY display_name,id LIMIT '.$limit;
        return Database::all($sql,$params);
    }

    public function get(TenantContext $context,int $customerId): array
    {
        $this->authorize($context,'customers.view');
        $customer=Database::one('SELECT id,display_name,phone,email,status,created_at,updated_at FROM customer_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$customerId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$customer)throw new \DomainException('Customer not found in current product and branch.');
        $customer['preferences']=Database::all('SELECT channel,purpose,is_allowed,updated_at FROM customer_contact_preferences WHERE customer_id=? AND tenant_id=? AND product_id=? ORDER BY purpose,channel',[$customerId,$context->tenantId,$context->productId]);
        return $customer;
    }

    public function setStatus(TenantContext $context,int $customerId,string $status): void
    {
        $this->authorize($context,'customers.manage');
        if(!in_array($status,['active','archived'],true))throw new \InvalidArgumentException('Invalid customer status.');
        $changed=Database::run('UPDATE customer_profiles SET status=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$status,$customerId,$context->tenantId,$context->productId,$context->branchId])->rowCount();
        if($changed!==1)throw new \DomainException('Customer not found in current product and branch.');
        Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'customer.status.changed','customer_profile',$customerId,json_encode(['status'=>$status,'product_id'=>$context->productId,'branch_id'=>$context->branchId],JSON_THROW_ON_ERROR)]);
    }

    public function setPreference(TenantContext $context,int $customerId,string $channel,string $purpose,bool $allowed,string $evidence='operator'): void
    {
        $this->authorize($context,'customers.manage');
        if(!in_array($channel,['sms','email','whatsapp'],true)||!in_array($purpose,['transactional','marketing'],true)||!preg_match('/^[a-z][a-z0-9._-]{1,59}$/',$evidence))throw new \InvalidArgumentException('Invalid contact preference.');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $customer=Database::one("SELECT id FROM customer_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='active' FOR UPDATE",[$customerId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$customer)throw new \DomainException('Customer not found in current product and branch.');
            Database::run('INSERT INTO customer_contact_preferences(tenant_id,product_id,customer_id,channel,purpose,is_allowed,updated_by) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE is_allowed=VALUES(is_allowed),updated_by=VALUES(updated_by)',[$context->tenantId,$context->productId,$customerId,$channel,$purpose,$allowed?1:0,$context->userId]);
            Database::run('INSERT INTO customer_consent_events(tenant_id,product_id,customer_id,channel,purpose,action,evidence_source,actor_user_id) VALUES(?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$customerId,$channel,$purpose,$allowed?'granted':'revoked',$evidence,$context->userId]);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'customer.contact_preference.changed','customer_profile',$customerId,json_encode(['channel'=>$channel,'purpose'=>$purpose,'allowed'=>$allowed],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function canContact(TenantContext $context,int $customerId,string $channel,string $purpose): bool
    {
        $this->authorize($context,'customers.view');
        return (int)Database::scalar("SELECT COUNT(*) FROM customer_contact_preferences p JOIN customer_profiles c ON c.id=p.customer_id AND c.tenant_id=p.tenant_id AND c.product_id=p.product_id WHERE c.id=? AND c.tenant_id=? AND c.product_id=? AND c.branch_id=? AND c.status='active' AND p.channel=? AND p.purpose=? AND p.is_allowed=1",[$customerId,$context->tenantId,$context->productId,$context->branchId,$channel,$purpose])===1;
    }

    private function authorize(TenantContext $context,string $permission): void
    {
        (new ModuleAccessService())->requirePermission($context,'customer-crm-engine',$permission);
    }
}
