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
        return (new QuotaService())->run($context,'customers',static fn(): int => Database::insert('INSERT INTO customer_profiles(tenant_id,product_id,branch_id,display_name,phone,email,created_by) VALUES(?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$name,$phone,$email,$context->userId]));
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
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'customer.contact_preference.changed','customer_profile',$customerId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'channel'=>$channel,'purpose'=>$purpose,'allowed'=>$allowed],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function canContact(TenantContext $context,int $customerId,string $channel,string $purpose): bool
    {
        $this->authorize($context,'customers.view');
        return (int)Database::scalar("SELECT COUNT(*) FROM customer_contact_preferences p JOIN customer_profiles c ON c.id=p.customer_id AND c.tenant_id=p.tenant_id AND c.product_id=p.product_id WHERE c.id=? AND c.tenant_id=? AND c.product_id=? AND c.branch_id=? AND c.status='active' AND p.channel=? AND p.purpose=? AND p.is_allowed=1",[$customerId,$context->tenantId,$context->productId,$context->branchId,$channel,$purpose])===1;
    }


    /** @return array<int,array<string,mixed>> */
    public function tags(TenantContext $context): array
    {
        $this->authorize($context,'customers.view');
        return Database::all('SELECT id,slug,label,created_at FROM customer_tags WHERE tenant_id=? AND product_id=? AND branch_id=? ORDER BY label,id',[$context->tenantId,$context->productId,$context->branchId]);
    }

    public function createTag(TenantContext $context,string $slug,string $label): int
    {
        $this->authorize($context,'customers.manage');
        $slug=strtolower(trim($slug));$label=trim($label);
        if(!preg_match('/^[a-z0-9][a-z0-9_-]{1,39}$/',$slug)||$label===''||mb_strlen($label)>80)throw new \InvalidArgumentException('Invalid customer tag slug or label.');
        return Database::insert('INSERT INTO customer_tags(tenant_id,product_id,branch_id,slug,label,created_by) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$slug,$label,$context->userId]);
    }

    public function assignTag(TenantContext $context,int $customerId,int $tagId): int
    {
        $this->authorize($context,'customers.manage');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $customer=Database::one('SELECT id FROM customer_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$customerId,$context->tenantId,$context->productId,$context->branchId]);
            $tag=Database::one('SELECT id FROM customer_tags WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$tagId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$customer||!$tag)throw new \DomainException('Customer or tag not found in current product and branch.');
            Database::run('INSERT IGNORE INTO customer_tag_assignments(tenant_id,product_id,branch_id,customer_id,tag_id,created_by) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$customerId,$tagId,$context->userId]);
            $id=(int)Database::scalar('SELECT id FROM customer_tag_assignments WHERE customer_id=? AND tag_id=?',[$customerId,$tagId]);
            $pdo->commit();return $id;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function removeTag(TenantContext $context,int $customerId,int $tagId): void
    {
        $this->authorize($context,'customers.manage');
        Database::run('DELETE FROM customer_tag_assignments WHERE customer_id=? AND tag_id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$customerId,$tagId,$context->tenantId,$context->productId,$context->branchId]);
    }

    public function customerTags(TenantContext $context,int $customerId): array
    {
        $this->authorize($context,'customers.view');
        $customer=Database::one('SELECT id FROM customer_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$customerId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$customer)throw new \DomainException('Customer not found in current product and branch.');
        return Database::all('SELECT t.id,t.slug,t.label,a.created_at AS assigned_at FROM customer_tag_assignments a JOIN customer_tags t ON t.id=a.tag_id AND t.tenant_id=a.tenant_id AND t.product_id=a.product_id AND t.branch_id=a.branch_id WHERE a.customer_id=? AND a.tenant_id=? AND a.product_id=? AND a.branch_id=? ORDER BY t.label,t.id',[$customerId,$context->tenantId,$context->productId,$context->branchId]);
    }

    public function recordInteraction(TenantContext $context,int $customerId,array $input): int
    {
        $this->authorize($context,'customers.manage');
        $type=strtolower(trim((string)($input['interaction_type']??'note')));
        $allowed=['note','call','meeting','email','sms','booking','order','support','status_change'];
        $summary=trim((string)($input['summary']??''));
        $subjectType=trim((string)($input['subject_type']??''));$subjectId=isset($input['subject_id'])?(int)$input['subject_id']:0;
        $key=trim((string)($input['idempotency_key']??''));
        $occurredAt=trim((string)($input['occurred_at']??''));$hasExplicitOccurredAt=$occurredAt!=='';
        if(!in_array($type,$allowed,true)||$summary===''||mb_strlen($summary)>500)throw new \InvalidArgumentException('Invalid interaction type or summary.');
        $subjectTypes=['booking','order','support_ticket','industry_record','manual'];
        if(($subjectType!==''&&!in_array($subjectType,$subjectTypes,true))||($subjectType===''&&$subjectId>0)||($subjectType!==''&&$subjectId<1))throw new \InvalidArgumentException('Invalid interaction subject reference.');
        if($key!==''&&!preg_match('/^[A-Za-z0-9._:-]{8,100}$/',$key))throw new \InvalidArgumentException('Invalid interaction idempotency key.');
        if($occurredAt!==''){
            $date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$occurredAt);
            $errors=\DateTimeImmutable::getLastErrors();
            if(!$date||($errors!==false&&($errors['warning_count']>0||$errors['error_count']>0))||$date->format('Y-m-d H:i:s')!==$occurredAt)throw new \InvalidArgumentException('Invalid interaction timestamp.');
        }else{$occurredAt=(new \DateTimeImmutable())->format('Y-m-d H:i:s');}
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $customer=Database::one('SELECT id FROM customer_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$customerId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$customer)throw new \DomainException('Customer not found in current product and branch.');
            if($key!==''){
                $existing=Database::one('SELECT id,customer_id,interaction_type,subject_type,subject_id,summary,occurred_at FROM customer_interactions WHERE tenant_id=? AND product_id=? AND branch_id=? AND idempotency_key=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$key]);
                if($existing){
                    if((int)$existing['customer_id']!==$customerId||$existing['interaction_type']!==$type||$existing['subject_type']!==($subjectType?:null)||(int)($existing['subject_id']??0)!==$subjectId||$existing['summary']!==$summary||($hasExplicitOccurredAt&&$existing['occurred_at']!==$occurredAt))throw new \DomainException('Interaction idempotency key was reused with different content.');
                    $pdo->commit();return (int)$existing['id'];
                }
            }
            $id=Database::insert('INSERT INTO customer_interactions(tenant_id,product_id,branch_id,customer_id,interaction_type,subject_type,subject_id,summary,idempotency_key,actor_user_id,occurred_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$customerId,$type,$subjectType?:null,$subjectId>0?$subjectId:null,$summary,$key?:null,$context->userId,$occurredAt]);
            $pdo->commit();return $id;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    /** Explicit CRM association for pilot aggregates that do not use the vertical workflow sidecar API. */
    public function linkOperationalAggregate(TenantContext $context,string $aggregateType,int $recordId,int $customerId): array
    {
        $this->authorize($context,'customers.manage');
        $map=[
            'kitchen_ticket'=>['table'=>'hospitality_kitchen_tickets','slug'=>'kitchen-ticket','branch_mode'=>'exact'],
            'education_student'=>['table'=>'education_students','slug'=>'education-student','branch_mode'=>'shared'],
        ];
        if(!isset($map[$aggregateType])||$recordId<1||$customerId<1)throw new \InvalidArgumentException('Unsupported CRM aggregate link.');
        $definition=$map[$aggregateType];
        $recordSql=$definition['branch_mode']==='shared'
            ?'SELECT id FROM '.$definition['table'].' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) FOR UPDATE'
            :'SELECT id FROM '.$definition['table'].' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE';
        $record=Database::one($recordSql,[$recordId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$record)throw new \DomainException('Operational record not found in current product and branch.');
        $customer=Database::one("SELECT id FROM customer_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='active' FOR UPDATE",[$customerId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$customer)throw new \DomainException('Active CRM customer not found in current product and branch.');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $existing=Database::one('SELECT id,customer_profile_id FROM industry_record_links WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_id=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$definition['slug'],$recordId]);
            if($existing&&(int)$existing['customer_profile_id']!==$customerId)throw new \DomainException('Operational record is already linked to another CRM customer.');
            if(!$existing)Database::insert('INSERT INTO industry_record_links(tenant_id,product_id,branch_id,industry_slug,record_id,customer_profile_id,created_by) VALUES(?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$definition['slug'],$recordId,$customerId,$context->userId]);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'crm.operational_record.linked',$aggregateType,$recordId,json_encode(['product_id'=>$context->productId,'customer_profile_id'=>$customerId,'branch_id'=>$context->branchId],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
            return ['aggregate_type'=>$aggregateType,'record_id'=>$recordId,'customer_profile_id'=>$customerId];
        }catch(\Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    }

    public function interactions(TenantContext $context,int $customerId,int $limit=50): array
    {
        $this->authorize($context,'customers.view');$limit=max(1,min(100,$limit));
        $customer=Database::one('SELECT id FROM customer_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$customerId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$customer)throw new \DomainException('Customer not found in current product and branch.');
        return Database::all('SELECT id,interaction_type,subject_type,subject_id,summary,actor_user_id,occurred_at,created_at FROM customer_interactions WHERE tenant_id=? AND product_id=? AND branch_id=? AND customer_id=? ORDER BY occurred_at DESC,id DESC LIMIT '.$limit,[$context->tenantId,$context->productId,$context->branchId,$customerId]);
    }

    private function authorize(TenantContext $context,string $permission): void
    {
        (new ModuleAccessService())->requirePermission($context,'customer-crm-engine',$permission);
    }
}
