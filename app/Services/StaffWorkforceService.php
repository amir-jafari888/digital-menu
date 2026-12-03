<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

final class StaffWorkforceService
{
    public function createProfile(TenantContext $context,array $input): int
    {
        $this->authorize($context,'workforce.manage');
        $name=trim((string)($input['display_name']??''));$title=trim((string)($input['job_title']??''));$userId=(int)($input['user_id']??0);
        $type=(string)($input['employment_type']??($userId>0?'employee':'contractor'));
        if($name===''||mb_strlen($name)>160||mb_strlen($title)>120||!in_array($type,['employee','contractor'],true)||($type==='employee'&&$userId<1))throw new \InvalidArgumentException('Invalid staff profile details.');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            (new QuotaService())->assertCanCreate($context,'staff');
            (new QuotaService())->assertCanCreate($context,'resources');
            $membershipId=null;
            if($userId>0){
                $membership=Database::one("SELECT tm.id,tm.branch_scope_mode FROM tenant_memberships tm JOIN users u ON u.id=tm.user_id WHERE tm.tenant_id=? AND tm.user_id=? AND tm.status='active' AND u.status='active' FOR UPDATE",[$context->tenantId,$userId]);
                if(!$membership)throw new \DomainException('Staff user must have an active membership in this tenant.');
                if($context->branchId===0&&$membership['branch_scope_mode']==='selected')throw new \DomainException('A branch-restricted member cannot be registered as tenant-wide staff.');
                if($context->branchId>0&&$membership['branch_scope_mode']==='selected'&&!Database::scalar('SELECT id FROM membership_branch_scopes WHERE membership_id=? AND branch_id=?',[(int)$membership['id'],$context->branchId]))throw new \DomainException('Staff membership is not authorized for this branch.');
                $membershipId=(int)$membership['id'];
            }
            $id=Database::insert('INSERT INTO staff_profiles(tenant_id,product_id,branch_id,membership_id,user_id,display_name,job_title,employment_type,created_by) VALUES(?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$membershipId,$userId>0?$userId:null,$name,$title,$type,$context->userId]);
            $resourceId=Database::insert("INSERT INTO resources(tenant_id,product_id,branch_id,resource_type,code,name,capacity_units,availability_mode,created_by) VALUES(?,?,?,'staff',?,?,1,'scheduled',?)",[$context->tenantId,$context->productId,$context->branchId,'STAFF-'.$id,$name,$context->userId]);
            Database::run('UPDATE staff_profiles SET resource_id=? WHERE id=?',[$resourceId,$id]);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'workforce.staff.created','staff_profile',$id,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'resource_id'=>$resourceId],JSON_THROW_ON_ERROR)]);
            $pdo->commit();return $id;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function list(TenantContext $context): array
    {
        $this->authorize($context,'workforce.view');
        return Database::all('SELECT id,user_id,resource_id,display_name,job_title,employment_type,status,branch_id,created_at FROM staff_profiles WHERE tenant_id=? AND product_id=? AND branch_id IN (0,?) ORDER BY display_name,id',[$context->tenantId,$context->productId,$context->branchId]);
    }

    public function addSkill(TenantContext $context,int $staffId,string $skillKey,int $proficiency=1): int
    {
        $this->authorize($context,'workforce.manage');
        if(!preg_match('/^[a-z][a-z0-9._-]{1,79}$/',$skillKey)||$proficiency<1||$proficiency>5)throw new \InvalidArgumentException('Invalid staff skill or proficiency.');
        $staff=$this->profile($context,$staffId);
        return Database::insert('INSERT INTO staff_skills(tenant_id,product_id,staff_id,skill_key,proficiency) VALUES(?,?,?,?,?)',[$context->tenantId,$context->productId,$staffId,$skillKey,$proficiency]);
    }

    public function addShift(TenantContext $context,int $staffId,int $weekday,string $opens,string $closes): int
    {
        $this->authorize($context,'workforce.manage');
if($weekday<1||$weekday>7||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/',$opens)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/',$closes))throw new \InvalidArgumentException('Invalid staff shift.');
        $openTime=strlen($opens)===5?$opens.':00':$opens;$closeTime=strlen($closes)===5?$closes.':00':$closes;
        if($openTime>=$closeTime)throw new \InvalidArgumentException('Overnight staff shifts are not supported; closing time must be after opening time.');
        $opens=$openTime;$closes=$closeTime;
        $staff=$this->profile($context,$staffId);
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $overlap=(int)Database::scalar('SELECT COUNT(*) FROM staff_shifts WHERE tenant_id=? AND product_id=? AND staff_id=? AND weekday=? AND is_active=1 AND opens_at<? AND closes_at>? ',[$context->tenantId,$context->productId,$staffId,$weekday,$closeTime,$openTime]);
            if($overlap>0)throw new \DomainException('Staff shifts cannot overlap across branches.');
            $id=Database::insert('INSERT INTO staff_shifts(tenant_id,product_id,branch_id,staff_id,weekday,opens_at,closes_at) VALUES(?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$staffId,$weekday,$opens,$closes]);
            Database::run('INSERT INTO resource_availability_rules(tenant_id,product_id,resource_id,weekday,opens_at,closes_at) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->productId,(int)$staff['resource_id'],$weekday,$opens,$closes]);
            $pdo->commit();return $id;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function addTimeOff(TenantContext $context,int $staffId,string $startsAt,string $endsAt,string $reason=''): int
    {
        $this->authorize($context,'workforce.manage');
        [$start,$end]=$this->range($startsAt,$endsAt);
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $staff=$this->profile($context,$staffId);
            Database::one('SELECT id FROM resources WHERE id=? AND tenant_id=? AND product_id=? FOR UPDATE',[(int)$staff['resource_id'],$context->tenantId,$context->productId]);
            $conflict=(int)Database::scalar("SELECT COUNT(*) FROM booking_resources br JOIN bookings b ON b.id=br.booking_id WHERE br.resource_id=? AND br.tenant_id=? AND br.product_id=? AND b.status IN ('pending','confirmed') AND b.starts_at<? AND b.ends_at>?",[(int)$staff['resource_id'],$context->tenantId,$context->productId,$end,$start]);
            if($conflict>0)throw new \DomainException('Time off overlaps an existing staff assignment.');
            $id=Database::insert('INSERT INTO staff_time_off(tenant_id,product_id,branch_id,staff_id,starts_at,ends_at,reason,created_by) VALUES(?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$staffId,$start,$end,mb_substr(trim($reason),0,255),$context->userId]);
            Database::run('INSERT INTO resource_blackouts(tenant_id,product_id,branch_id,resource_id,starts_at,ends_at,reason,created_by) VALUES(?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,(int)$staff['resource_id'],$start,$end,mb_substr(trim($reason),0,255),$context->userId]);
            $pdo->commit();return $id;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function assign(TenantContext $context,int $staffId,string $referenceType,int $referenceId,string $code,string $key,string $title,string $startsAt,string $endsAt): int
    {
        $this->authorize($context,'workforce.assignments.manage');
        if(!preg_match('/^[a-z][a-z0-9._-]{1,39}$/',$referenceType)||$referenceId<1)throw new \InvalidArgumentException('Invalid work reference.');
        $code=strtoupper(trim($code));$title=trim($title);
        try{$start=(new \DateTimeImmutable($startsAt))->format('Y-m-d H:i:s');$end=(new \DateTimeImmutable($endsAt))->format('Y-m-d H:i:s');}
        catch(\Throwable){throw new \InvalidArgumentException('Invalid staff assignment time range.');}
        if($end<=$start||$title===''||mb_strlen($title)>180)throw new \InvalidArgumentException('Invalid staff assignment details.');
        $pdo=Database::pdo();$ownsTransaction=!$pdo->inTransaction();if($ownsTransaction)$pdo->beginTransaction();
        try {
            $staff=$this->profile($context,$staffId);
            $existing=Database::one('SELECT id,branch_id,booking_id FROM staff_assignments WHERE tenant_id=? AND product_id=? AND reference_type=? AND reference_id=? AND staff_id=? FOR UPDATE',[$context->tenantId,$context->productId,$referenceType,$referenceId,$staffId]);
            if($existing){
                if((int)$existing['branch_id']!==$context->branchId)throw new \DomainException('This staff assignment already exists in another branch scope.');
                $booking=Database::one('SELECT code,title,starts_at,ends_at,status FROM bookings WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[(int)$existing['booking_id'],$context->tenantId,$context->productId,$context->branchId]);
                if(!$booking||$booking['code']!==$code||$booking['title']!==$title||$booking['starts_at']!==$start||$booking['ends_at']!==$end||!in_array($booking['status'],['pending','confirmed'],true))throw new \DomainException('Staff assignment reference was reused with different booking details.');
                if($ownsTransaction)$pdo->commit();return (int)$existing['id'];
            }
            $bookingId=(new ResourceBookingService())->createBooking($context,[
                'code'=>$code,'title'=>$title,'starts_at'=>$start,'ends_at'=>$end,
                'idempotency_key'=>$key,'resources'=>[['resource_id'=>(int)$staff['resource_id'],'capacity_units'=>1]],
            ]);
            $assignmentId=Database::insert('INSERT INTO staff_assignments(tenant_id,product_id,branch_id,staff_id,booking_id,reference_type,reference_id,created_by) VALUES(?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$staffId,$bookingId,$referenceType,$referenceId,$context->userId]);
            if($ownsTransaction)$pdo->commit();return $assignmentId;
        } catch(\Throwable $e) {
            if($ownsTransaction&&$pdo->inTransaction())$pdo->rollBack();
            throw $e;
        }
    }

    public function transitionAssignment(TenantContext $context,int $assignmentId,string $status,string $reason=''): void
    {
        $this->authorize($context,'workforce.assignments.manage');
        if(!in_array($status,['completed','canceled'],true))throw new \InvalidArgumentException('Unsupported staff assignment transition.');
        $pdo=Database::pdo();$ownsTransaction=!$pdo->inTransaction();if($ownsTransaction)$pdo->beginTransaction();
        try {
            $assignment=Database::one('SELECT id,booking_id,status FROM staff_assignments WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$assignmentId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$assignment)throw new \DomainException('Staff assignment not found in current scope.');
            if($assignment['status']===$status){if($ownsTransaction)$pdo->commit();return;}
            if($assignment['status']!=='assigned')throw new \DomainException('Staff assignment is already terminal.');
            (new ResourceBookingService())->transitionBooking($context,(int)$assignment['booking_id'],$status,$reason);
            Database::run('UPDATE staff_assignments SET status=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$status,$assignmentId,$context->tenantId,$context->productId,$context->branchId]);
            if($ownsTransaction)$pdo->commit();
        } catch(\Throwable $e) {
            if($ownsTransaction&&$pdo->inTransaction())$pdo->rollBack();
            throw $e;
        }
    }

    private function profile(TenantContext $context,int $id): array
    {
        $row=Database::one("SELECT id,resource_id,branch_id,membership_id FROM staff_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND status='active' FOR UPDATE",[$id,$context->tenantId,$context->productId,$context->branchId]);
        if(!$row)throw new \DomainException('Active staff profile not found in current scope.');
        if((int)$row['branch_id']===0&&(int)($row['membership_id']??0)>0) {
            $membership=Database::one("SELECT branch_scope_mode FROM tenant_memberships WHERE id=? AND tenant_id=? AND status='active'",[(int)$row['membership_id'],$context->tenantId]);
            if(!$membership)throw new \DomainException('Staff membership is no longer active.');
            if($membership['branch_scope_mode']==='selected'&&($context->branchId===0||!Database::scalar('SELECT id FROM membership_branch_scopes WHERE membership_id=? AND branch_id=?',[(int)$row['membership_id'],$context->branchId])))throw new \DomainException('Staff membership is not authorized for this branch.');
        }
        return $row;
    }
    private function range(string $from,string $to): array
    {
        foreach([$from,$to] as $v)if(!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',$v))throw new \InvalidArgumentException('Staff availability uses YYYY-MM-DD HH:MM:SS business-local timestamps.');
        $a=new \DateTimeImmutable($from);$b=new \DateTimeImmutable($to);if($b<=$a)throw new \InvalidArgumentException('Staff time-off range must be positive.');
        return [$a->format('Y-m-d H:i:s'),$b->format('Y-m-d H:i:s')];
    }
    private function authorize(TenantContext $context,string $permission): void {(new ModuleAccessService())->requirePermission($context,'staff-workforce-engine',$permission);}
}
