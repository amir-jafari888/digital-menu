<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

final class SecureDocumentService
{
    private const SUBJECT_TABLES = [
        'booking'=>'bookings','customer'=>'customer_profiles','staff'=>'staff_profiles','inventory_item'=>'inventory_items',
        'kitchen_ticket'=>'hospitality_kitchen_tickets','salon_appointment'=>'salon_appointments',
        'education_student'=>'education_students','education_course'=>'education_courses','education_class'=>'education_classes','education_enrollment'=>'education_enrollments',
        'gym_membership'=>'gym_memberships','apparel_variant'=>'apparel_variants','real_estate_listing'=>'real_estate_listings',
        'travel_booking'=>'travel_bookings','hotel_reservation'=>'hotel_reservations','auto_repair_work_order'=>'auto_repair_work_orders',
        'car_wash_job'=>'car_wash_queue','petshop_item'=>'petshop_catalog_items','clinic_appointment'=>'clinic_appointments',
        'veterinary_appointment'=>'veterinary_appointments','bakery_order'=>'bakery_custom_orders','florist_order'=>'florist_orders',
        'laundry_order'=>'laundry_orders','cleaning_request'=>'cleaning_requests','photography_project'=>'photography_projects',
        'event_booking'=>'event_bookings','service_work_order'=>'service_work_orders',
    ];
    private const MAX_BYTES=20971520;
    private const MIME_EXTENSIONS=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png','text/plain'=>'txt'];

    public function upload(TenantContext $context,string $subjectType,int $subjectId,array $file): int
    {
        $this->authorize($context,'documents.manage');
        $this->assertSubjectExists($context,$subjectType,$subjectId);
        $industry=(string)Database::scalar("SELECT i.slug FROM saas_products p JOIN industries i ON i.id=p.industry_id WHERE p.id=? AND p.status<>'disabled'",[$context->productId]);
        if(in_array($industry,['clinic','veterinary'],true))throw new \DomainException('Clinical and veterinary documents are disabled until the sensitive-data policy is approved.');
        if(!isset($file['error'],$file['tmp_name'],$file['size'],$file['name'])||(int)$file['error']!==UPLOAD_ERR_OK||!is_uploaded_file((string)$file['tmp_name']))throw new \InvalidArgumentException('A valid uploaded document is required.');
        $size=(int)$file['size'];if($size<1||$size>self::MAX_BYTES)throw new \InvalidArgumentException('Document size must be between 1 byte and 20 MB.');
        $finfo=new \finfo(FILEINFO_MIME_TYPE);$mime=(string)$finfo->file((string)$file['tmp_name']);
        if(!isset(self::MIME_EXTENSIONS[$mime]))throw new \InvalidArgumentException('Unsupported document type. Only PDF, JPEG, PNG and plain text are allowed.');
        $original=mb_substr(preg_replace('/[\x00-\x1F\x7F]/u','',basename((string)$file['name']))??'document',0,255);
        $key=bin2hex(random_bytes(32));$root=$this->privateRoot();$directory=$root.'/tenant-'.$context->tenantId.'/product-'.$context->productId.'/branch-'.$context->branchId;
        if(!is_dir($directory)&&!mkdir($directory,0700,true)&&!is_dir($directory))throw new \RuntimeException('Private document directory could not be created.');
        @chmod($directory,0700);
        $path=$directory.'/'.$key.'.'.self::MIME_EXTENSIONS[$mime];
        if(!move_uploaded_file((string)$file['tmp_name'],$path))throw new \RuntimeException('Uploaded document could not be stored.');
        @chmod($path,0600);
        $hash=hash_file('sha256',$path);if($hash===false){@unlink($path);throw new \RuntimeException('Document integrity hash could not be calculated.');}
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            Database::one('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$context->tenantId]);
            $previous=Database::one('SELECT id,version_number FROM secure_documents WHERE tenant_id=? AND product_id=? AND branch_id=? AND subject_type=? AND subject_id=? ORDER BY version_number DESC LIMIT 1 FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$subjectType,$subjectId]);
            $version=$previous?(int)$previous['version_number']+1:1;
            $id=Database::insert('INSERT INTO secure_documents(tenant_id,product_id,branch_id,subject_type,subject_id,previous_version_id,version_number,storage_key,original_name,mime_type,byte_size,sha256,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$subjectType,$subjectId,$previous?(int)$previous['id']:null,$version,$key,$original,$mime,$size,$hash,$context->userId]);
            $this->event($context,$id,'uploaded');
            $pdo->commit();return $id;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();@unlink($path);throw $e;}
    }

    public function listForSubject(TenantContext $context,string $subjectType,int $subjectId): array
    {
        $this->authorize($context,'documents.view');
        $this->assertSubjectExists($context,$subjectType,$subjectId);
        return Database::all("SELECT id,subject_type,subject_id,version_number,original_name,mime_type,byte_size,sha256,status,created_at FROM secure_documents WHERE tenant_id=? AND product_id=? AND branch_id=? AND subject_type=? AND subject_id=? AND status='active' ORDER BY version_number DESC,id DESC",[$context->tenantId,$context->productId,$context->branchId,$subjectType,$subjectId]);
    }

    public function resolveForDownload(TenantContext $context,int $documentId): array
    {
        $this->authorize($context,'documents.view');
        $row=Database::one("SELECT id,subject_type,subject_id,storage_key,original_name,mime_type,byte_size,sha256 FROM secure_documents WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='active'",[$documentId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$row)throw new \DomainException('Document not found in current tenant, product and branch.');
        $this->assertSubjectExists($context,(string)$row['subject_type'],(int)$row['subject_id']);
        $root=$this->privateRoot();$matches=glob($root.'/tenant-'.$context->tenantId.'/product-'.$context->productId.'/branch-'.$context->branchId.'/'.$row['storage_key'].'.*')?:[];
        if(count($matches)!==1)throw new \RuntimeException('Private document bytes are missing or ambiguous.');
        $real=realpath($matches[0]);
        if($real===false||!str_starts_with($real,$root.DIRECTORY_SEPARATOR)||!is_file($real))throw new \RuntimeException('Private document path validation failed.');
        if(hash_file('sha256',$real)!==$row['sha256'])throw new \RuntimeException('Private document integrity check failed.');
        $this->event($context,$documentId,'downloaded');
        return ['path'=>$real,'name'=>$row['original_name'],'mime'=>$row['mime_type'],'size'=>(int)$row['byte_size']];
    }

    public function softDelete(TenantContext $context,int $documentId): void
    {
        $this->authorize($context,'documents.manage');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $changed=Database::run("UPDATE secure_documents SET status='deleted',deleted_at=NOW() WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='active'",[$documentId,$context->tenantId,$context->productId,$context->branchId])->rowCount();
            if($changed!==1)throw new \DomainException('Active document not found in current scope.');
            $this->event($context,$documentId,'deleted');
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    private function assertSubjectExists(TenantContext $context,string $subjectType,int $subjectId): void
    {
        if($subjectId<1||!isset(self::SUBJECT_TABLES[$subjectType]))throw new \InvalidArgumentException('Unsupported or invalid document subject type.');
        $table=self::SUBJECT_TABLES[$subjectType];
        $exists=Database::scalar('SELECT id FROM '.$table.' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? LIMIT 1',[$subjectId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$exists)throw new \DomainException('Document subject not found in the current tenant, product and branch.');
    }

    private function privateRoot(): string
    {
        $configured=trim((string)getenv('PRIVATE_STORAGE_PATH'));
        if($configured===''||$configured[0]!==DIRECTORY_SEPARATOR)throw new \RuntimeException('PRIVATE_STORAGE_PATH must be an absolute directory outside the public web root.');
        if(!is_dir($configured)&&!mkdir($configured,0700,true)&&!is_dir($configured))throw new \RuntimeException('Private storage root could not be created.');
        $root=realpath($configured);if($root===false)throw new \RuntimeException('Private storage root is unavailable.');
        $doc=(string)($_SERVER['DOCUMENT_ROOT']??'');$doc=$doc!==''?realpath($doc):false;
        if($doc!==false&&($root===$doc||str_starts_with($root,rtrim($doc,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)))throw new \RuntimeException('Private storage root must not be inside the public web root.');
        @chmod($root,0700);return $root;
    }

    private function event(TenantContext $context,int $documentId,string $action): void
    {
        Database::run('INSERT INTO secure_document_access_events(tenant_id,product_id,document_id,action,actor_user_id) VALUES(?,?,?,?,?)',[$context->tenantId,$context->productId,$documentId,$action,$context->userId]);
    }
    private function authorize(TenantContext $context,string $permission): void {(new ModuleAccessService())->requirePermission($context,'secure-document-engine',$permission);}
}
