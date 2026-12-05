<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

final class SalonService
{
    private const APPOINTMENT_TRANSITIONS = [
        'pending' => ['confirmed','canceled','no_show'],
        'confirmed' => ['completed','canceled','no_show'],
        'completed' => [],
        'canceled' => [],
        'no_show' => [],
    ];

    /** @return array<string,mixed> */
    public function dashboardWorkflowDefinition(TenantContext $context): array
    {
        $this->authorize($context,'salon.appointments.view');
        $canManage = true;
        try {
            $this->authorize($context,'salon.appointments.manage');
        } catch (\DomainException) {
            $canManage = false;
        }
        $canCreate = $canManage;
        if ($canCreate) {
            try {
                $this->authorize($context,'salon.services.view');
                $this->authorize($context,'salon.staff.view');
            } catch (\DomainException) {
                $canCreate = false;
            }
        }
        return [
            'industry' => 'salon',
            'subject_type' => 'salon_appointment',
            'statuses' => array_keys(self::APPOINTMENT_TRANSITIONS),
            'transitions' => $canManage ? self::APPOINTMENT_TRANSITIONS : [],
            'status_labels' => [
                'pending'=>'در انتظار','confirmed'=>'تأییدشده','completed'=>'تکمیل‌شده',
                'canceled'=>'لغوشده','no_show'=>'عدم مراجعه',
            ],
            'fields' => [
                'service_id'=>['type'=>'select','label'=>'خدمت','required'=>true,'options_resource'=>'salon/services','options_key'=>'services','option_label'=>'name'],
                'staff_id'=>['type'=>'select','label'=>'کارمند','required'=>true,'options_resource'=>'salon/staff','options_key'=>'staff','option_label'=>'display_name'],
                'customer_name'=>['type'=>'string','label'=>'نام مشتری','required'=>true],
                'customer_phone'=>['type'=>'string','label'=>'شماره تماس','required'=>false],
                'starts_at'=>['type'=>'datetime','label'=>'زمان شروع','required'=>true],
                'note'=>['type'=>'string','label'=>'توضیحات','required'=>false],
            ],
            'can_manage' => $canManage,
            'create_allowed' => $canCreate,
            'requires_code' => false,
        ];
    }

    public function services(TenantContext $context): array
    {
        $this->authorize($context,'salon.services.view');
        return Database::all(
            'SELECT id,code,name,duration_minutes,price,is_active,branch_id
             FROM salon_services
             WHERE tenant_id=? AND product_id=? AND is_active=1 AND branch_id IN (0,?)
             ORDER BY name,id',
            [$context->tenantId,$context->productId,$context->branchId]
        );
    }

    public function createService(TenantContext $context,array $input): int
    {
        $this->authorize($context,'salon.services.manage');
        $code=strtolower(trim((string)($input['code']??'')));
        $name=trim((string)($input['name']??''));
        $duration=(int)($input['duration_minutes']??0);
        $price=(int)($input['price']??-1);
        if(!preg_match('/^[a-z0-9][a-z0-9_-]{1,59}$/',$code)||$name===''||mb_strlen($name)>160||$duration<5||$duration>480||$price<0){
            throw new \InvalidArgumentException('Invalid salon service details.');
        }
        return Database::insert(
            'INSERT INTO salon_services(tenant_id,product_id,branch_id,code,name,duration_minutes,price,created_by)
             VALUES(?,?,?,?,?,?,?,?)',
            [$context->tenantId,$context->productId,$context->branchId,$code,$name,$duration,$price,$context->userId]
        );
    }

    public function staff(TenantContext $context): array
    {
        $this->authorize($context,'salon.staff.view');
        return Database::all(
            'SELECT id,user_id,display_name,commission_percent,is_active,branch_id
             FROM salon_staff
             WHERE tenant_id=? AND product_id=? AND is_active=1 AND branch_id IN (0,?)
             ORDER BY display_name,id',
            [$context->tenantId,$context->productId,$context->branchId]
        );
    }

    public function createStaff(TenantContext $context,array $input): int
    {
        $this->authorize($context,'salon.staff.manage');
        $name=trim((string)($input['display_name']??''));
        $userId=isset($input['user_id'])?(int)$input['user_id']:0;
        $membershipId=null;$membershipScopeMode='all';
        $commission=$this->percentage($input['commission_percent']??0);
        if($name===''||mb_strlen($name)>120)throw new \InvalidArgumentException('Staff display name is required.');
        if($userId>0){
            $membership=Database::one(
                "SELECT tm.id,tm.branch_scope_mode FROM tenant_memberships tm JOIN users u ON u.id=tm.user_id
                 WHERE tm.tenant_id=? AND tm.user_id=? AND tm.status='active' AND u.status='active'",
                [$context->tenantId,$userId]
            );
            if(!$membership)throw new \DomainException('Staff login must belong to an active tenant member.');
            $membershipId=(int)$membership['id'];$membershipScopeMode=(string)$membership['branch_scope_mode'];
            if($context->branchId===0&&$membership['branch_scope_mode']==='selected')throw new \DomainException('A branch-restricted member cannot be registered as tenant-wide salon staff.');
            if($context->branchId>0&&$membership['branch_scope_mode']==='selected'&&!Database::scalar(
                'SELECT id FROM membership_branch_scopes WHERE membership_id=? AND branch_id=?',
                [(int)$membership['id'],$context->branchId]
            ))throw new \DomainException('Staff login is not authorized for this branch.');
        }
        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            $existingProfile=$userId>0?Database::one("SELECT id,resource_id,branch_id,membership_id FROM staff_profiles WHERE tenant_id=? AND product_id=? AND user_id=? AND status='active' FOR UPDATE",[$context->tenantId,$context->productId,$userId]):null;
            if($existingProfile){
                if(!in_array((int)$existingProfile['branch_id'],[0,$context->branchId],true)||(int)($existingProfile['resource_id']??0)<1||($membershipId!==null&&(int)($existingProfile['membership_id']??0)!==$membershipId))throw new \DomainException('Existing workforce profile is not available in this salon branch.');
                $staffProfileId=(int)$existingProfile['id'];$resourceId=(int)$existingProfile['resource_id'];
                $staffBranchId=((int)$existingProfile['branch_id']===0&&$membershipScopeMode!=='selected')?0:$context->branchId;
                $sharedResource=Database::one("SELECT id FROM resources WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND resource_type='staff' AND status='active' FOR UPDATE",[$resourceId,$context->tenantId,$context->productId,$context->branchId]);
                if(!$sharedResource)throw new \DomainException('Existing workforce profile has no active Staff Resource in this product and branch.');
            }else{
                $staffBranchId=$context->branchId;
                $staffProfileId=Database::insert(
                    'INSERT INTO staff_profiles(tenant_id,product_id,branch_id,membership_id,user_id,display_name,job_title,employment_type,created_by)
                     VALUES(?,?,?,?,?,?,?,?,?)',
                    [$context->tenantId,$context->productId,$context->branchId,$membershipId,$userId>0?$userId:null,$name,'Salon specialist',$userId>0?'employee':'contractor',$context->userId]
                );
                $resourceId=Database::insert("INSERT INTO resources(tenant_id,product_id,branch_id,resource_type,code,name,capacity_units,availability_mode,status,created_by) VALUES(?,?,?,'staff',?,?,1,'scheduled','active',?)",[$context->tenantId,$context->productId,$context->branchId,'SALON-STAFF-'.$staffProfileId,$name,$context->userId]);
                Database::run('UPDATE staff_profiles SET resource_id=? WHERE id=? AND tenant_id=? AND product_id=?',[$resourceId,$staffProfileId,$context->tenantId,$context->productId]);
            }
            $existingSalonLink=Database::one('SELECT id FROM salon_staff WHERE staff_profile_id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) FOR UPDATE',[$staffProfileId,$context->tenantId,$context->productId,$staffBranchId]);
            if($existingSalonLink)throw new \DomainException('This Staff Workforce profile is already registered with the salon in this branch scope.');
            $staffId=Database::insert(
                'INSERT INTO salon_staff(tenant_id,product_id,branch_id,user_id,display_name,commission_percent,resource_id,staff_profile_id)
                 VALUES(?,?,?,?,?,?,?,?)',
                [$context->tenantId,$context->productId,$staffBranchId,$userId>0?$userId:null,$name,$commission,$resourceId,$staffProfileId]
            );
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'salon.staff.resource_linked','salon_staff',$staffId,json_encode(['product_id'=>$context->productId,'resource_id'=>$resourceId,'branch_id'=>$context->branchId],JSON_THROW_ON_ERROR)]);
            $pdo->commit();return $staffId;
        } catch (\Throwable $error) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
    }

    public function addStaffShift(TenantContext $context,int $staffId,int $weekday,string $opens,string $closes): int
    {
        $this->authorize($context,'salon.staff.manage');
        if($weekday<1||$weekday>7||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$opens)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$closes)||$opens>=$closes)throw new \InvalidArgumentException('Salon staff shifts require a valid weekday and same-day opening/closing times.');
        $openTime=$opens.':00';$closeTime=$closes.':00';
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $staff=Database::one('SELECT id,staff_profile_id,resource_id FROM salon_staff WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND is_active=1 FOR UPDATE',[$staffId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$staff||(int)($staff['staff_profile_id']??0)<1||(int)($staff['resource_id']??0)<1)throw new \DomainException('Salon staff must be linked to a shared Staff profile and Resource.');
            $existing=Database::one('SELECT id FROM staff_shifts WHERE tenant_id=? AND product_id=? AND staff_id=? AND weekday=? AND opens_at=? AND closes_at=? AND is_active=1 FOR UPDATE',[$context->tenantId,$context->productId,(int)$staff['staff_profile_id'],$weekday,$openTime,$closeTime]);
            if($existing){
                Database::run('INSERT IGNORE INTO resource_availability_rules(tenant_id,product_id,resource_id,weekday,opens_at,closes_at) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->productId,(int)$staff['resource_id'],$weekday,$openTime,$closeTime]);
                Database::run("UPDATE resources SET availability_mode='scheduled' WHERE id=? AND tenant_id=? AND product_id=?",[(int)$staff['resource_id'],$context->tenantId,$context->productId]);
                $pdo->commit();return (int)$existing['id'];
            }
            $overlap=(int)Database::scalar('SELECT COUNT(*) FROM staff_shifts WHERE tenant_id=? AND product_id=? AND staff_id=? AND weekday=? AND is_active=1 AND opens_at<? AND closes_at>? ',[$context->tenantId,$context->productId,(int)$staff['staff_profile_id'],$weekday,$closeTime,$openTime]);
            if($overlap>0)throw new \DomainException('Salon staff shifts cannot overlap across branches.');
            $id=Database::insert('INSERT INTO staff_shifts(tenant_id,product_id,branch_id,staff_id,weekday,opens_at,closes_at) VALUES(?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,(int)$staff['staff_profile_id'],$weekday,$openTime,$closeTime]);
            Database::run('INSERT INTO resource_availability_rules(tenant_id,product_id,resource_id,weekday,opens_at,closes_at) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->productId,(int)$staff['resource_id'],$weekday,$openTime,$closeTime]);
            Database::run("UPDATE resources SET availability_mode='scheduled' WHERE id=? AND tenant_id=? AND product_id=?",[(int)$staff['resource_id'],$context->tenantId,$context->productId]);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'salon.staff.shift.created','salon_staff',$staffId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'staff_profile_id'=>(int)$staff['staff_profile_id'],'weekday'=>$weekday,'opens_at'=>$openTime,'closes_at'=>$closeTime],JSON_THROW_ON_ERROR)]);
            $pdo->commit();return $id;
        }catch(\Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    }

    public function appointments(TenantContext $context,string $from,string $to): array
    {
        $this->authorize($context,'salon.appointments.view');
        $start=$this->dateTime($from);
        $end=$this->dateTime($to);
        if($end<=$start||$end->getTimestamp()-$start->getTimestamp()>31*86400)throw new \InvalidArgumentException('Appointment range must be positive and no longer than 31 days.');
        return Database::all(
            'SELECT a.id,a.booking_id,a.customer_profile_id,a.service_id,s.name AS service_name,a.staff_id,st.display_name AS staff_name,
                    a.customer_name,a.customer_phone,a.starts_at,a.ends_at,a.status,a.price_snapshot,
                    a.commission_percent_snapshot,a.note
             FROM salon_appointments a
             JOIN salon_services s ON s.id=a.service_id AND s.tenant_id=a.tenant_id AND s.product_id=a.product_id
             JOIN salon_staff st ON st.id=a.staff_id AND st.tenant_id=a.tenant_id AND st.product_id=a.product_id
             WHERE a.tenant_id=? AND a.product_id=? AND a.branch_id=? AND a.starts_at>=? AND a.starts_at<?
             ORDER BY a.starts_at,a.id',
            [$context->tenantId,$context->productId,$context->branchId,$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s')]
        );
    }

    public function appointmentDetail(TenantContext $context,int $appointmentId): array
    {
        $this->authorize($context,'salon.appointments.view');
        if($appointmentId<1)throw new \InvalidArgumentException('Invalid appointment identifier.');
        $appointment=Database::one(
            'SELECT a.id,a.booking_id,a.customer_profile_id,a.service_id,s.name AS service_name,a.staff_id,st.display_name AS staff_name,
                    a.customer_name,a.customer_phone,a.starts_at,a.ends_at,a.status,a.price_snapshot,
                    a.commission_percent_snapshot,a.note
             FROM salon_appointments a
             JOIN salon_services s ON s.id=a.service_id AND s.tenant_id=a.tenant_id AND s.product_id=a.product_id
             JOIN salon_staff st ON st.id=a.staff_id AND st.tenant_id=a.tenant_id AND st.product_id=a.product_id
             WHERE a.id=? AND a.tenant_id=? AND a.product_id=? AND a.branch_id=?',
            [$appointmentId,$context->tenantId,$context->productId,$context->branchId]
        );
        if(!$appointment)throw new \DomainException('Appointment not found in the selected tenant and branch.');
        return $appointment;
    }

    public function bookAppointment(TenantContext $context,array $input): int
    {
        $this->authorize($context,'salon.appointments.manage');
        $serviceId=(int)($input['service_id']??0);
        $staffId=(int)($input['staff_id']??0);
        $customer=trim((string)($input['customer_name']??''));
        $phone=trim((string)($input['customer_phone']??''));
        $customerProfileId=(int)($input['customer_id']??0);
        $starts=$this->dateTime((string)($input['starts_at']??''));
        $note=mb_substr(trim((string)($input['note']??'')),0,500);
        if($serviceId<1||$staffId<1||$customer===''||mb_strlen($customer)>120||mb_strlen($phone)>20||$starts<new \DateTimeImmutable()) {
            throw new \InvalidArgumentException('Invalid salon appointment details or start time.');
        }
        $idempotencyKey=trim((string)($input['idempotency_key']??''));
        if($idempotencyKey==='') {
            $idempotencyKey='salon-'.hash('sha256',json_encode([$context->tenantId,$context->productId,$context->branchId,$serviceId,$staffId,$customer,$phone,$starts->format('Y-m-d H:i:s'),$note,$customerProfileId],JSON_THROW_ON_ERROR));
        }
        if(!preg_match('/^[A-Za-z0-9._:-]{8,100}$/',$idempotencyKey))throw new \InvalidArgumentException('Invalid salon appointment idempotency key.');

        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            $staff=Database::one(
                'SELECT id,branch_id,resource_id,commission_percent FROM salon_staff
                 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND is_active=1 FOR UPDATE',
                [$staffId,$context->tenantId,$context->productId,$context->branchId]
            );
            if(!$staff||!(int)$staff['resource_id'])throw new \DomainException('Active salon staff member is not linked to a shared resource.');
            $service=Database::one(
                'SELECT id,name,duration_minutes,price FROM salon_services
                 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND is_active=1',
                [$serviceId,$context->tenantId,$context->productId,$context->branchId]
            );
            if(!$service)throw new \DomainException('Active salon service not found in this product and branch.');
            if($customerProfileId>0&&!Database::scalar("SELECT id FROM customer_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='active' FOR UPDATE",[$customerProfileId,$context->tenantId,$context->productId,$context->branchId])) {
                throw new \DomainException('Selected CRM customer is not active in the current product and branch.');
            }
            $ends=$starts->modify('+' . (int)$service['duration_minutes'] . ' minutes');
            $startValue=$starts->format('Y-m-d H:i:s');$endValue=$ends->format('Y-m-d H:i:s');
            $existing=Database::one(
                'SELECT id,branch_id,service_id,staff_id,customer_name,customer_phone,customer_profile_id,starts_at,ends_at,note
                 FROM salon_appointments WHERE tenant_id=? AND product_id=? AND idempotency_key=? FOR UPDATE',
                [$context->tenantId,$context->productId,$idempotencyKey]
            );
            if($existing) {
                if((int)$existing['branch_id']!==$context->branchId||(int)$existing['service_id']!==$serviceId||(int)$existing['staff_id']!==$staffId||$existing['customer_name']!==$customer||$existing['customer_phone']!==$phone||(int)($existing['customer_profile_id']??0)!==$customerProfileId||$existing['starts_at']!==$startValue||$existing['ends_at']!==$endValue||$existing['note']!==$note) {
                    throw new \DomainException('Salon appointment idempotency key was reused with a different payload.');
                }
                $pdo->commit();return (int)$existing['id'];
            }

            $id=Database::insert(
                "INSERT INTO salon_appointments
                    (tenant_id,product_id,branch_id,service_id,staff_id,customer_profile_id,idempotency_key,customer_name,customer_phone,starts_at,ends_at,status,price_snapshot,commission_percent_snapshot,note,created_by)
                 VALUES(?,?,?,?,?,?,?,?,?, ?,?,'confirmed',?,?,?,?)",
                [$context->tenantId,$context->productId,$context->branchId,$serviceId,$staffId,$customerProfileId>0?$customerProfileId:null,$idempotencyKey,$customer,$phone,$startValue,$endValue,(int)$service['price'],$staff['commission_percent'],$note,$context->userId]
            );
            $bookingId=(new ResourceBookingService())->createBooking($context,[
                'code'=>'SALON-APPT-'.$id,
                'title'=>mb_substr((string)$service['name'].' - '.$customer,0,180),
                'starts_at'=>$startValue,
                'ends_at'=>$endValue,
                'idempotency_key'=>'salon-booking-'.$id,
                'customer_id'=>$customerProfileId>0?$customerProfileId:null,
                'note'=>$note,
                'resources'=>[['resource_id'=>(int)$staff['resource_id'],'capacity_units'=>1]],
            ]);
            Database::run('UPDATE salon_appointments SET booking_id=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$bookingId,$id,$context->tenantId,$context->productId,$context->branchId]);
            Database::run(
                "INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json)
                 VALUES(?,?,'salon.appointment.created','salon_appointment',?,?)",
                [$context->tenantId,$context->userId,$id,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'staff_id'=>$staffId,'service_id'=>$serviceId,'booking_id'=>$bookingId,'customer_profile_id'=>$customerProfileId?:null],JSON_THROW_ON_ERROR)]
            );
            $pdo->commit();return $id;
        } catch(\Throwable $error) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
    }

    public function rescheduleAppointment(TenantContext $context,int $appointmentId,string $startsAt): void
    {
        $this->authorize($context,'salon.appointments.manage');
        $starts=$this->dateTime($startsAt);
        if($starts<new \DateTimeImmutable())throw new \InvalidArgumentException('Salon appointments can only be moved to a future time.');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $appointment=Database::one('SELECT a.id,a.status,a.booking_id,a.starts_at,a.ends_at,s.duration_minutes FROM salon_appointments a JOIN salon_services s ON s.id=a.service_id AND s.tenant_id=a.tenant_id AND s.product_id=a.product_id WHERE a.id=? AND a.tenant_id=? AND a.product_id=? AND a.branch_id=? FOR UPDATE',[$appointmentId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$appointment)throw new \DomainException('Appointment not found in selected scope.');
            if(!in_array($appointment['status'],['pending','confirmed'],true)||(int)($appointment['booking_id']??0)<1)throw new \DomainException('Only active appointments with a shared Booking can be rescheduled.');
            $ends=$starts->modify('+'.(int)$appointment['duration_minutes'].' minutes');
            $startValue=$starts->format('Y-m-d H:i:s');$endValue=$ends->format('Y-m-d H:i:s');
            if($appointment['starts_at']===$startValue&&$appointment['ends_at']===$endValue){$pdo->commit();return;}
            (new ResourceBookingService())->rescheduleBooking($context,(int)$appointment['booking_id'],$startValue,$endValue);
            Database::run('UPDATE salon_appointments SET starts_at=?,ends_at=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$startValue,$endValue,$appointmentId,$context->tenantId,$context->productId,$context->branchId]);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'salon.appointment.rescheduled','salon_appointment',$appointmentId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'from'=>$appointment['starts_at'],'to'=>$startValue],JSON_THROW_ON_ERROR)]);
            (new WorkflowReportingService())->recordTransition($context,'salon_appointment',$appointmentId,'rescheduled',(string)$appointment['starts_at'],$startValue,'');
            $pdo->commit();
        }catch(\Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    }

    public function transitionAppointment(TenantContext $context,int $appointmentId,string $nextStatus): void
    {
        $this->authorize($context,'salon.appointments.manage');
        $allowed=self::APPOINTMENT_TRANSITIONS;
        $pdo=Database::pdo();
        $pdo->beginTransaction();
        try{
            $appointment=Database::one(
                'SELECT id,status,staff_id,booking_id,price_snapshot,commission_percent_snapshot
                 FROM salon_appointments WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',
                [$appointmentId,$context->tenantId,$context->productId,$context->branchId]
            );
            if(!$appointment)throw new \DomainException('Appointment not found in selected scope.');
            $current=(string)$appointment['status'];
            if($current===$nextStatus){$pdo->commit();return;}
            if(!in_array($nextStatus,$allowed[$current]??[],true))throw new \DomainException('Salon appointment transition is not allowed.');
            Database::run(
                'UPDATE salon_appointments SET status=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',
                [$nextStatus,$appointmentId,$context->tenantId,$context->productId,$context->branchId]
            );
            $bookingId=(int)($appointment['booking_id']??0);
            if($bookingId>0) {
                (new ResourceBookingService())->transitionBooking($context,$bookingId,$nextStatus,'Salon appointment '.$nextStatus);
            }
            if($nextStatus==='completed'){
                $gross=(int)$appointment['price_snapshot'];
                $rate=(float)$appointment['commission_percent_snapshot'];
                $commission=(int)round($gross*$rate/100);
                Database::run(
                    "INSERT IGNORE INTO salon_commissions
                        (tenant_id,product_id,branch_id,appointment_id,staff_id,gross_amount,commission_percent,commission_amount,status)
                     VALUES(?,?,?,?,?,?,?,?,'pending')",
                    [$context->tenantId,$context->productId,$context->branchId,$appointmentId,(int)$appointment['staff_id'],$gross,$rate,$commission]
                );
            }
            Database::run(
                "INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json)
                 VALUES(?,?,'salon.appointment.transition','salon_appointment',?,?)",
                [$context->tenantId,$context->userId,$appointmentId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'from'=>$current,'to'=>$nextStatus],JSON_THROW_ON_ERROR)]
            );
                        (new WorkflowReportingService())->recordTransition($context,'salon_appointment',$appointmentId,'status.changed',$current,$nextStatus,'');
$pdo->commit();
        }catch(\Throwable $error){
            if($pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
    }

    public function commissions(TenantContext $context,int $limit=50): array
    {
        $this->authorize($context,'salon.commissions.view');
        $limit=max(1,min(100,$limit));
        return Database::all(
            'SELECT c.id,c.appointment_id,c.staff_id,s.display_name AS staff_name,c.gross_amount,
                    c.commission_percent,c.commission_amount,c.status,c.created_at
             FROM salon_commissions c JOIN salon_staff s ON s.id=c.staff_id AND s.tenant_id=c.tenant_id AND s.product_id=c.product_id
             WHERE c.tenant_id=? AND c.product_id=? AND c.branch_id=? ORDER BY c.id DESC LIMIT '.$limit,
            [$context->tenantId,$context->productId,$context->branchId]
        );
    }

    private function authorize(TenantContext $context,string $permission): void
    {
        (new ModuleAccessService())->requirePermission($context,'salon-operations',$permission);
    }

    private function percentage(mixed $value): string
    {
        if(!is_scalar($value)||!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/',trim((string)$value)))throw new \InvalidArgumentException('Invalid commission percentage.');
        $number=(float)$value;
        if($number<0||$number>100)throw new \InvalidArgumentException('Commission percentage must be between 0 and 100.');
        return number_format($number,2,'.','');
    }

    private function dateTime(string $value): \DateTimeImmutable
    {
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value);
        $errors=\DateTimeImmutable::getLastErrors();
        if(!$date||($errors!==false&&($errors['warning_count']>0||$errors['error_count']>0))||$date->format('Y-m-d H:i:s')!==$value){
            throw new \InvalidArgumentException('Date/time must use YYYY-MM-DD HH:MM:SS in the configured application timezone.');
        }
        return $date;
    }
}
