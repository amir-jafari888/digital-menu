<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

final class NotificationService
{
    public function createTemplate(TenantContext $context,array $input): int
    {
        $this->authorize($context,'notifications.manage');
        $key=strtolower(trim((string)($input['template_key']??'')));$channel=(string)($input['channel']??'');$purpose=(string)($input['purpose']??'transactional');
        $locale=trim((string)($input['locale']??'fa-IR'));$subject=trim((string)($input['subject_template']??''));$body=trim((string)($input['body_template']??''));
        if(!preg_match('/^[a-z][a-z0-9._-]{1,79}$/',$key)||!in_array($channel,['sms','email','whatsapp'],true)||!in_array($purpose,['transactional','marketing'],true)||!preg_match('/^[a-z]{2}(?:-[A-Za-z0-9]{2,8})?$/',$locale)||mb_strlen($subject)>200||$body===''||mb_strlen($body)>10000)throw new \InvalidArgumentException('Invalid notification template.');
        return Database::insert('INSERT INTO notification_templates(tenant_id,product_id,template_key,channel,purpose,locale,subject_template,body_template,created_by) VALUES(?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$key,$channel,$purpose,$locale,$subject,$body,$context->userId]);
    }

    public function enqueue(TenantContext $context,int $customerId,string $templateKey,array $payload,string $idempotencyKey): int
    {
        $this->authorize($context,'notifications.manage');
        if(!preg_match('/^[a-z][a-z0-9._-]{1,79}$/',$templateKey)||!preg_match('/^[A-Za-z0-9._:-]{8,100}$/',$idempotencyKey)||count($payload)>50)throw new \InvalidArgumentException('Invalid notification request.');
        foreach($payload as $key=>$value)if(!is_string($key)||!preg_match('/^[a-z][a-z0-9_]{0,39}$/',$key)||(!is_scalar($value)&&$value!==null))throw new \InvalidArgumentException('Notification payload must contain simple named scalar values.');
        $template=Database::one('SELECT id,channel,purpose,subject_template,body_template FROM notification_templates WHERE tenant_id=? AND product_id=? AND template_key=? AND is_active=1 ORDER BY id DESC LIMIT 1',[$context->tenantId,$context->productId,$templateKey]);
        if(!$template)throw new \DomainException('Active notification template not found.');
        $customer=Database::one("SELECT id,phone,email FROM customer_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='active'",[$customerId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$customer)throw new \DomainException('Active customer not found in current product and branch.');
        $channel=(string)$template['channel'];$purpose=(string)$template['purpose'];
        $allowed=(int)Database::scalar('SELECT COUNT(*) FROM customer_contact_preferences WHERE customer_id=? AND tenant_id=? AND product_id=? AND channel=? AND purpose=? AND is_allowed=1',[$customerId,$context->tenantId,$context->productId,$channel,$purpose]);
        if($allowed!==1)throw new \DomainException('Notification blocked: explicit customer consent is required for this channel and purpose.');
        if(($channel==='email'&&(string)$customer['email']==='')||($channel!=='email'&&(string)$customer['phone']===''))throw new \DomainException('Customer has no destination address for the selected channel.');
        $subject=$this->render((string)$template['subject_template'],$payload);
        $body=$this->render((string)$template['body_template'],$payload);
        $json=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $existing=Database::one('SELECT id,customer_id,template_id,payload_json FROM notification_outbox WHERE tenant_id=? AND product_id=? AND idempotency_key=?',[$context->tenantId,$context->productId,$idempotencyKey]);
        if($existing){
            $existingPayload=json_decode((string)$existing['payload_json'],true);
            $canonicalExisting=is_array($existingPayload)?$existingPayload:[];
            $canonicalIncoming=$payload;
            ksort($canonicalExisting,SORT_STRING);ksort($canonicalIncoming,SORT_STRING);
            if((int)$existing['customer_id']!==$customerId||(int)$existing['template_id']!==(int)$template['id']||$canonicalExisting!==$canonicalIncoming)throw new \DomainException('Notification idempotency key was reused with a different payload.');
            return (int)$existing['id'];
        }
        return (new QuotaService())->run($context,'notifications_monthly',static fn(): int => Database::insert('INSERT INTO notification_outbox(tenant_id,product_id,branch_id,customer_id,template_id,channel,purpose,payload_json,rendered_subject,rendered_body,idempotency_key,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$customerId,(int)$template['id'],$channel,$purpose,$json,$subject,$body,$idempotencyKey,$context->userId]));
    }

    /** Claims one message atomically. A transport adapter must deliver it and then call markSent/markFailed. */
    public function claimNext(TenantContext $context): ?array
    {
        $this->authorize($context,'notifications.manage');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            Database::run("UPDATE notification_outbox SET status='retry',locked_at=NULL,next_attempt_at=NOW() WHERE tenant_id=? AND product_id=? AND branch_id=? AND status='processing' AND locked_at<NOW()-INTERVAL 5 MINUTE",[$context->tenantId,$context->productId,$context->branchId]);
            $row=Database::one("SELECT n.id,n.customer_id,n.channel,n.purpose,n.rendered_subject,n.rendered_body,c.phone,c.email,c.status AS customer_status
                FROM notification_outbox n JOIN customer_profiles c ON c.id=n.customer_id AND c.tenant_id=n.tenant_id AND c.product_id=n.product_id AND c.branch_id=n.branch_id
                WHERE n.tenant_id=? AND n.product_id=? AND n.branch_id=? AND n.status IN ('pending','retry') AND n.next_attempt_at<=NOW()
                ORDER BY n.id LIMIT 1 FOR UPDATE SKIP LOCKED",[$context->tenantId,$context->productId,$context->branchId]);
            if(!$row){$pdo->commit();return null;}
            if($row['customer_status']!=='active'){
                Database::run("UPDATE notification_outbox SET status='dead',last_error='Customer is not active' WHERE id=?",[(int)$row['id']]);
                $this->event($context,(int)$row['id'],'dead','Customer is not active');
                $pdo->commit();return null;
            }
            $allowed=(int)Database::scalar('SELECT COUNT(*) FROM customer_contact_preferences WHERE customer_id=? AND tenant_id=? AND product_id=? AND channel=? AND purpose=? AND is_allowed=1',[(int)$row['customer_id'],$context->tenantId,$context->productId,$row['channel'],$row['purpose']]);
            if($allowed!==1){
                Database::run("UPDATE notification_outbox SET status='dead',last_error='Consent was revoked before delivery' WHERE id=?",[(int)$row['id']]);
                $this->event($context,(int)$row['id'],'consent_blocked','Consent revoked before delivery');
                $pdo->commit();return null;
            }
            $destination=$row['channel']==='email'?(string)$row['email']:(string)$row['phone'];
            if($destination===''){
                Database::run("UPDATE notification_outbox SET status='dead',last_error='Customer destination is missing' WHERE id=?",[(int)$row['id']]);
                $this->event($context,(int)$row['id'],'dead','Customer destination is missing');
                $pdo->commit();return null;
            }
            Database::run("UPDATE notification_outbox SET status='processing',attempts=attempts+1,locked_at=NOW() WHERE id=?",[(int)$row['id']]);
            $this->event($context,(int)$row['id'],'claimed','Delivery attempt claimed');
            $pdo->commit();
            return ['id'=>(int)$row['id'],'channel'=>$row['channel'],'destination'=>$destination,'subject'=>$row['rendered_subject'],'body'=>$row['rendered_body']];
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function markSent(TenantContext $context,int $notificationId): void
    {
        $this->authorize($context,'notifications.manage');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            $changed=Database::run("UPDATE notification_outbox SET status='sent',sent_at=NOW(),locked_at=NULL,last_error='' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='processing'",[$notificationId,$context->tenantId,$context->productId,$context->branchId])->rowCount();
            if($changed!==1)throw new \DomainException('Processing notification not found in current scope.');
            $this->event($context,$notificationId,'sent','Delivery adapter reported success');
            $pdo->commit();
        } catch(\Throwable $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $e;
        }
    }

    public function markFailed(TenantContext $context,int $notificationId,string $error,int $maxAttempts=5): void
    {
        $this->authorize($context,'notifications.manage');
        if($maxAttempts<1||$maxAttempts>20)throw new \InvalidArgumentException('Invalid notification retry limit.');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            $row=Database::one("SELECT attempts FROM notification_outbox WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='processing' FOR UPDATE",[$notificationId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$row)throw new \DomainException('Processing notification not found in current scope.');
            $attempts=(int)$row['attempts'];$dead=$attempts>=$maxAttempts;$delay=min(3600,30*(2**min(7,max(0,$attempts-1))));
            $next=(new \DateTimeImmutable())->modify('+'.$delay.' seconds')->format('Y-m-d H:i:s');
            $changed=Database::run('UPDATE notification_outbox SET status=?,locked_at=NULL,next_attempt_at=?,last_error=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status=\'processing\'',[$dead?'dead':'retry',$next,mb_substr(trim($error),0,500),$notificationId,$context->tenantId,$context->productId,$context->branchId])->rowCount();
            if($changed!==1)throw new \DomainException('Processing notification not found in current scope.');
            $this->event($context,$notificationId,$dead?'dead':'retry_scheduled',mb_substr(trim($error),0,500));
            $pdo->commit();
        } catch(\Throwable $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $e;
        }
    }

    public function list(TenantContext $context,int $limit=50): array
    {
        $this->authorize($context,'notifications.view');$limit=max(1,min(100,$limit));
        return Database::all('SELECT id,customer_id,template_id,channel,purpose,status,attempts,next_attempt_at,sent_at,last_error,created_at FROM notification_outbox WHERE tenant_id=? AND product_id=? AND branch_id=? ORDER BY id DESC LIMIT '.$limit,[$context->tenantId,$context->productId,$context->branchId]);
    }

    private function render(string $template,array $payload): string
    {
        return preg_replace_callback('/\\{\\{([a-z][a-z0-9_]{0,39})\\}\\}/',static fn(array $m):string=>array_key_exists($m[1],$payload)?(string)$payload[$m[1]]:'',$template)??$template;
    }
    private function event(TenantContext $context,int $id,string $type,string $detail): void
    {
        Database::run('INSERT INTO notification_delivery_events(tenant_id,product_id,notification_id,event_type,detail) VALUES(?,?,?,?,?)',[$context->tenantId,$context->productId,$id,$type,mb_substr($detail,0,500)]);
    }
    private function authorize(TenantContext $context,string $permission): void {(new ModuleAccessService())->requirePermission($context,'notification-engine',$permission);}
}
