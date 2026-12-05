<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;
use Throwable;
use App\Core\Database;
use App\Core\TenantContext;

final class ResourceBookingService
{
    public function resources(TenantContext $context): array
    {
        $this->authorize($context,'resources.view');
        return Database::all(
            'SELECT r.id,r.branch_id,r.resource_type,r.code,r.name,r.capacity_units,r.availability_mode,r.status,COALESCE(p.buffer_before_minutes,0) AS buffer_before_minutes,COALESCE(p.buffer_after_minutes,0) AS buffer_after_minutes
             FROM resources r LEFT JOIN resource_booking_policies p ON p.resource_id=r.id AND p.tenant_id=r.tenant_id AND p.product_id=r.product_id WHERE r.tenant_id=? AND r.product_id=? AND r.branch_id IN (0,?) ORDER BY r.resource_type,r.name,r.id',
            [$context->tenantId,$context->productId,$context->branchId]
        );
    }

    public function createResource(TenantContext $context,array $input): int
    {
        $this->authorize($context,'resources.manage');
        $type=strtolower(trim((string)($input['resource_type']??'')));
        $code=strtoupper(trim((string)($input['code']??'')));
        $name=trim((string)($input['name']??''));
        $capacity=(int)($input['capacity_units']??1);
        $mode=(string)($input['availability_mode']??'always');
        $bufferBefore=(int)($input['buffer_before_minutes']??0);$bufferAfter=(int)($input['buffer_after_minutes']??0);
        if(!preg_match('/^[a-z][a-z0-9_-]{1,38}$/',$type)||!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,59}$/',$code)||$name===''||mb_strlen($name)>160||$capacity<1||$capacity>10000||$bufferBefore<0||$bufferBefore>1440||$bufferAfter<0||$bufferAfter>1440||!in_array($mode,['always','scheduled'],true)) {
            throw new \InvalidArgumentException('Invalid resource type, code, name, capacity or availability mode.');
        }
        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            (new QuotaService())->assertCanCreate($context,'resources');
            $id=Database::insert(
                'INSERT INTO resources(tenant_id,product_id,branch_id,resource_type,code,name,capacity_units,availability_mode,created_by)
                 VALUES(?,?,?,?,?,?,?,?,?)',
                [$context->tenantId,$context->productId,$context->branchId,$type,$code,$name,$capacity,$mode,$context->userId]
            );
            Database::run('INSERT INTO resource_booking_policies(tenant_id,product_id,resource_id,buffer_before_minutes,buffer_after_minutes) VALUES(?,?,?,?,?)',[$context->tenantId,$context->productId,$id,$bufferBefore,$bufferAfter]);
            $pdo->commit();return $id;
        } catch (\Throwable $error) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
    }

    public function addAvailabilityRule(TenantContext $context,int $resourceId,int $weekday,string $opens,string $closes): int
    {
        $this->authorize($context,'resources.manage');
if($weekday<1||$weekday>7||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/',$opens)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/',$closes))throw new \InvalidArgumentException('Invalid weekly availability window.');
        $openTime=strlen($opens)===5?$opens.':00':$opens;$closeTime=strlen($closes)===5?$closes.':00':$closes;
        if($openTime>=$closeTime)throw new \InvalidArgumentException('Overnight availability is not supported; closing time must be after opening time.');
        $resource=$this->resource($context,$resourceId,true);
        if($resource['availability_mode']!=='scheduled')throw new \DomainException('Availability rules can only be attached to scheduled resources.');
        return Database::insert('INSERT INTO resource_availability_rules(tenant_id,product_id,resource_id,weekday,opens_at,closes_at) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->productId,$resourceId,$weekday,$opens,$closes]);
    }

    public function addBlackout(TenantContext $context,int $resourceId,string $startsAt,string $endsAt,string $reason=''): int
    {
        $this->authorize($context,'resources.manage');
        [$start,$end]=$this->range($startsAt,$endsAt);
        $reason=mb_substr(trim($reason),0,255);
        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            $resource=$this->resource($context,$resourceId,true);
            $conflict=(int)Database::scalar(
                "SELECT COUNT(*) FROM booking_resources br JOIN bookings b ON b.id=br.booking_id AND b.tenant_id=br.tenant_id AND b.product_id=br.product_id
                 LEFT JOIN resource_booking_policies p ON p.resource_id=br.resource_id AND p.tenant_id=br.tenant_id AND p.product_id=br.product_id
                 WHERE br.resource_id=? AND br.tenant_id=? AND br.product_id=? AND b.status IN ('pending','confirmed') AND DATE_SUB(b.starts_at,INTERVAL COALESCE(p.buffer_before_minutes,0) MINUTE)<? AND DATE_ADD(b.ends_at,INTERVAL COALESCE(p.buffer_after_minutes,0) MINUTE)>?",
                [$resourceId,$context->tenantId,$context->productId,$end,$start]
            );
            if($conflict>0)throw new DomainException('Blackout overlaps an active booking.');
            $id=Database::insert('INSERT INTO resource_blackouts(tenant_id,product_id,branch_id,resource_id,starts_at,ends_at,reason,created_by) VALUES(?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$resourceId,$start,$end,$reason,$context->userId]);
            $this->audit($context,'resource.blackout.created',$id,['resource_id'=>$resourceId,'starts_at'=>$start,'ends_at'=>$end]);
            $pdo->commit();return $id;
        } catch(Throwable $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $e;
        }
    }

    public function availability(TenantContext $context,int $resourceId,string $startsAt,string $endsAt,int $units=1): array
    {
        $this->authorize($context,'resources.view');
        if($units<1||$units>10000)throw new \InvalidArgumentException('Invalid requested capacity.');
        [$start,$end]=$this->range($startsAt,$endsAt);
        $resource=$this->resource($context,$resourceId,false);
        return $this->checkAvailability($context,$resource,$start,$end,$units);
    }

    /** @param array<int,array{resource_id:int,capacity_units?:int}> $allocations */
    public function createBooking(TenantContext $context,array $input): int
    {
        $this->authorize($context,'bookings.manage');
        $code=strtoupper(trim((string)($input['code']??'')));
        $title=trim((string)($input['title']??''));
        $key=trim((string)($input['idempotency_key']??''));
        if(!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,59}$/',$code)||$title===''||mb_strlen($title)>180||!preg_match('/^[A-Za-z0-9._:-]{8,100}$/',$key))throw new \InvalidArgumentException('Invalid booking code, title or idempotency key.');
        [$start,$end]=$this->range((string)($input['starts_at']??''),(string)($input['ends_at']??''));
        $allocations=$input['resources']??[];
        if(!is_array($allocations)||$allocations===[])throw new \InvalidArgumentException('At least one resource allocation is required.');
        $normalized=[];
        foreach($allocations as $allocation){
            if(!is_array($allocation))throw new \InvalidArgumentException('Invalid booking resource allocation.');
            $id=(int)($allocation['resource_id']??0);$units=(int)($allocation['capacity_units']??1);
            if($id<1||$units<1||$units>10000)throw new \InvalidArgumentException('Invalid resource allocation.');
            $normalized[$id]=max($normalized[$id]??0,$units);
        }
        ksort($normalized,SORT_NUMERIC);
        $status=(string)($input['status']??'confirmed');
        if(!in_array($status,['pending','confirmed'],true))throw new \InvalidArgumentException('New booking status must be pending or confirmed.');
        $pdo=Database::pdo();$ownsTransaction=!$pdo->inTransaction();if($ownsTransaction)$pdo->beginTransaction();
        try{
            $customerId=isset($input['customer_id'])?(int)$input['customer_id']:0;
            if($customerId>0&&!Database::scalar("SELECT id FROM customer_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='active' FOR UPDATE",[$customerId,$context->tenantId,$context->productId,$context->branchId]))throw new \DomainException('Customer not found in current product and branch.');
            $existing=Database::one('SELECT id,branch_id,code,title,starts_at,ends_at,status,note,customer_id FROM bookings WHERE tenant_id=? AND product_id=? AND idempotency_key=? FOR UPDATE',[$context->tenantId,$context->productId,$key]);
            if($existing){
                $saved=Database::all('SELECT resource_id,capacity_units FROM booking_resources WHERE booking_id=? ORDER BY resource_id',[(int)$existing['id']]);
                $expected=[];foreach($normalized as $rid=>$units)$expected[]=['resource_id'=>(int)$rid,'capacity_units'=>(int)$units];
                if((int)$existing['branch_id']!==$context->branchId||$existing['code']!==$code||$existing['title']!==$title||$existing['starts_at']!==$start||$existing['ends_at']!==$end||$existing['status']!==$status||$existing['note']!==mb_substr(trim((string)($input['note']??'')),0,500)||(int)($existing['customer_id']??0)!==$customerId||$saved!==$expected)throw new \DomainException('Idempotency key was already used for a different booking payload or branch.');
                if($ownsTransaction)$pdo->commit();return (int)$existing['id'];
            }
            (new QuotaService())->assertCanCreate($context,'bookings');
            $resources=[];
            foreach($normalized as $id=>$units){
                $resource=$this->resource($context,(int)$id,true);
                $result=$this->checkAvailability($context,$resource,$start,$end,(int)$units);
                if(!$result['available'])throw new \DomainException('Resource is unavailable or has insufficient capacity: '.$resource['code']);
                $resources[]=['id'=>(int)$id,'units'=>(int)$units];
            }
            $id=Database::insert(
                'INSERT INTO bookings(tenant_id,product_id,branch_id,code,title,customer_id,starts_at,ends_at,status,idempotency_key,note,created_by)
                 VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',
                [$context->tenantId,$context->productId,$context->branchId,$code,$title,$customerId>0?$customerId:null,$start,$end,$status,$key,mb_substr(trim((string)($input['note']??'')),0,500),$context->userId]
            );
            foreach($resources as $resource)Database::run(
                'INSERT INTO booking_resources(tenant_id,product_id,branch_id,booking_id,resource_id,capacity_units) VALUES(?,?,?,?,?,?)',
                [$context->tenantId,$context->productId,$context->branchId,$id,$resource['id'],$resource['units']]
            );
            Database::run('INSERT INTO booking_events(tenant_id,product_id,booking_id,from_status,to_status,reason,actor_user_id) VALUES(?,?,?,NULL,?,?,?)',[$context->tenantId,$context->productId,$id,$status,'created',$context->userId]);
            $this->audit($context,'booking.created',$id,['resource_count'=>count($resources),'starts_at'=>$start,'ends_at'=>$end]);
                        (new WorkflowReportingService())->recordTransition($context,'booking',$id,'created','',$status,'');
if($ownsTransaction)$pdo->commit();return $id;
        }catch(\Throwable $e){if($ownsTransaction&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
    }


    public function rescheduleBooking(TenantContext $context,int $bookingId,string $startsAt,string $endsAt): void
    {
        $this->authorize($context,'bookings.manage');
        [$start,$end]=$this->range($startsAt,$endsAt);
        $pdo=Database::pdo();$ownsTransaction=!$pdo->inTransaction();if($ownsTransaction)$pdo->beginTransaction();
        try{
            $booking=Database::one("SELECT id,status,starts_at,ends_at FROM bookings WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE",[$bookingId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$booking)throw new \DomainException('Booking not found in current scope.');
            if(!in_array($booking['status'],['pending','confirmed'],true))throw new \DomainException('Only pending or confirmed bookings can be rescheduled.');
            $allocations=Database::all('SELECT resource_id,capacity_units FROM booking_resources WHERE booking_id=? AND tenant_id=? AND product_id=? ORDER BY resource_id',[$bookingId,$context->tenantId,$context->productId]);
            if($allocations===[])throw new \DomainException('Booking has no resource allocation and cannot be rescheduled.');
            foreach($allocations as $allocation){
                $resource=$this->resource($context,(int)$allocation['resource_id'],true);
                $availability=$this->checkAvailability($context,$resource,$start,$end,(int)$allocation['capacity_units'],$bookingId);
                if(!$availability['available'])throw new \DomainException('Resource is unavailable for the requested reschedule window: '.$resource['code']);
            }
            $oldStart=(string)$booking['starts_at'];$oldEnd=(string)$booking['ends_at'];
            if($oldStart===$start&&$oldEnd===$end){if($ownsTransaction)$pdo->commit();return;}
            Database::run('UPDATE bookings SET starts_at=?,ends_at=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$start,$end,$bookingId,$context->tenantId,$context->productId,$context->branchId]);
            $this->audit($context,'booking.rescheduled',$bookingId,['from_starts_at'=>$oldStart,'from_ends_at'=>$oldEnd,'to_starts_at'=>$start,'to_ends_at'=>$end]);
            (new WorkflowReportingService())->recordTransition($context,'booking',$bookingId,'rescheduled',$oldStart,$start,'',['from_ends_at'=>$oldEnd,'to_ends_at'=>$end]);
            if($ownsTransaction)$pdo->commit();
        }catch(\Throwable $e){if($ownsTransaction&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
    }


    /** Create an all-or-nothing daily or weekly recurring booking series. */
    public function createRecurringBookings(TenantContext $context,array $input): array
    {
        $this->authorize($context,'bookings.manage');
        $frequency=(string)($input['frequency']??'weekly');$interval=(int)($input['interval']??1);$occurrences=(int)($input['occurrences']??0);
        $seriesKey=trim((string)($input['series_key']??''));$booking=$input['booking']??null;
        if(!in_array($frequency,['daily','weekly'],true)||$interval<1||$interval>12||$occurrences<2||$occurrences>52||!preg_match('/^[A-Za-z0-9._:-]{8,80}$/',$seriesKey)||!is_array($booking))throw new \InvalidArgumentException('Recurring booking requires daily/weekly frequency, interval 1-12, 2-52 occurrences, a series key and a booking payload.');
        [$start,$end]=$this->range((string)($booking['starts_at']??''),(string)($booking['ends_at']??''));
        $baseCode=strtoupper(trim((string)($booking['code']??'')));$baseKey=trim((string)($booking['idempotency_key']??''));$title=trim((string)($booking['title']??''));
        if(!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,52}$/',$baseCode)||!preg_match('/^[A-Za-z0-9._:-]{8,80}$/',$baseKey)||$title==='')throw new \InvalidArgumentException('Invalid recurring booking template.');
        $payloadHash=hash('sha256',json_encode(['frequency'=>$frequency,'interval'=>$interval,'occurrences'=>$occurrences,'booking'=>$booking],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        $pdo=Database::pdo();$ownsTransaction=!$pdo->inTransaction();if($ownsTransaction)$pdo->beginTransaction();
        try{
            $existing=Database::one('SELECT id,payload_hash FROM booking_recurrence_groups WHERE tenant_id=? AND product_id=? AND branch_id=? AND series_key=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$seriesKey]);
            if($existing){
                if(!hash_equals((string)$existing['payload_hash'],$payloadHash))throw new DomainException('Recurring series key was reused with a different payload.');
                $rows=Database::all('SELECT booking_id FROM booking_recurrence_instances WHERE group_id=? AND tenant_id=? AND product_id=? AND branch_id=? ORDER BY occurrence_index',[(int)$existing['id'],$context->tenantId,$context->productId,$context->branchId]);
                if(count($rows)!==$occurrences)throw new DomainException('Recurring series is incomplete and requires operator review.');
                if($ownsTransaction)$pdo->commit();
                return ['group_id'=>(int)$existing['id'],'booking_ids'=>array_map(static fn(array $row):int=>(int)$row['booking_id'],$rows)];
            }
            $groupId=Database::insert('INSERT INTO booking_recurrence_groups(tenant_id,product_id,branch_id,series_key,frequency,interval_count,occurrence_count,payload_hash,created_by) VALUES(?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$seriesKey,$frequency,$interval,$occurrences,$payloadHash,$context->userId]);
            $ids=[];$utc=new \DateTimeZone('UTC');$duration=(new \DateTimeImmutable($end,$utc))->getTimestamp()-(new \DateTimeImmutable($start,$utc))->getTimestamp();
            for($index=0;$index<$occurrences;$index++){
                $offset=$frequency==='daily'?$interval*$index:$interval*7*$index;
                $occurrenceStart=(new \DateTimeImmutable($start,$utc))->modify('+'.$offset.' days');$occurrenceEnd=$occurrenceStart->modify('+'.$duration.' seconds');
                $suffix='-R'.str_pad((string)($index+1),2,'0',STR_PAD_LEFT);
                $payload=$booking;$payload['code']=substr($baseCode,0,60-strlen($suffix)).$suffix;$payload['idempotency_key']=$baseKey.$suffix;
                if(strlen($payload['idempotency_key'])>100)throw new \InvalidArgumentException('Recurring idempotency key is too long.');
                $payload['starts_at']=$occurrenceStart->format('Y-m-d H:i:s');$payload['ends_at']=$occurrenceEnd->format('Y-m-d H:i:s');
                $id=$this->createBooking($context,$payload);
                Database::insert('INSERT INTO booking_recurrence_instances(tenant_id,product_id,branch_id,group_id,booking_id,occurrence_index) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$groupId,$id,$index+1]);
                $ids[]=$id;
            }
            $this->audit($context,'booking.recurrence.created',$groupId,['frequency'=>$frequency,'interval'=>$interval,'occurrences'=>count($ids)]);
            if($ownsTransaction)$pdo->commit();
            return ['group_id'=>$groupId,'booking_ids'=>$ids];
        }catch(\Throwable $error){if($ownsTransaction&&$pdo->inTransaction())$pdo->rollBack();throw $error;}
    }

    public function transitionBooking(TenantContext $context,int $bookingId,string $next,string $reason=''): void
    {
        $this->authorize($context,'bookings.manage');
        $allowed=['pending'=>['confirmed','canceled','no_show'],'confirmed'=>['canceled','no_show','completed'],'canceled'=>[],'no_show'=>[],'completed'=>[]];
        $pdo=Database::pdo();$ownsTransaction=!$pdo->inTransaction();if($ownsTransaction)$pdo->beginTransaction();
        try{
            $booking=Database::one('SELECT id,status FROM bookings WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$bookingId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$booking)throw new \DomainException('Booking not found in current scope.');
            $from=(string)$booking['status'];
            if(!in_array($next,$allowed[$from]??[],true))throw new \DomainException('Invalid booking state transition.');
            Database::run('UPDATE bookings SET status=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$next,$bookingId,$context->tenantId,$context->productId,$context->branchId]);
            Database::run('INSERT INTO booking_events(tenant_id,product_id,booking_id,from_status,to_status,reason,actor_user_id) VALUES(?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$bookingId,$from,$next,mb_substr(trim($reason),0,255),$context->userId]);
            $this->audit($context,'booking.'.$next,$bookingId,['from'=>$from,'to'=>$next]);
                        (new WorkflowReportingService())->recordTransition($context,'booking',$bookingId,'status.changed',$from,$next,$reason);
if($ownsTransaction)$pdo->commit();
        }catch(\Throwable $e){if($ownsTransaction&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function bookings(TenantContext $context,string $from,string $to,int $limit=50): array
    {
        $this->authorize($context,'bookings.view');[$start,$end]=$this->range($from,$to);$limit=max(1,min(100,$limit));
        return Database::all('SELECT b.id,b.code,b.title,b.starts_at,b.ends_at,b.status,GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR \, \') AS resources FROM bookings b LEFT JOIN booking_resources br ON br.booking_id=b.id AND br.tenant_id=b.tenant_id AND br.product_id=b.product_id LEFT JOIN resources r ON r.id=br.resource_id WHERE b.tenant_id=? AND b.product_id=? AND b.branch_id=? AND b.starts_at<? AND b.ends_at>? GROUP BY b.id ORDER BY b.starts_at,b.id LIMIT '.$limit,[$context->tenantId,$context->productId,$context->branchId,$end,$start]);
    }

    private function checkAvailability(TenantContext $context,array $resource,string $start,string $end,int $units,int $excludeBookingId=0): array
    {
        if($resource['status']!=='active'||$units>(int)$resource['capacity_units'])return ['available'=>false,'capacity'=>(int)$resource['capacity_units'],'allocated'=>0,'requested'=>$units];
        $bufferStart=(new \DateTimeImmutable($start))->modify('-'.(int)($resource['buffer_before_minutes']??0).' minutes')->format('Y-m-d H:i:s');
        $bufferEnd=(new \DateTimeImmutable($end))->modify('+'.(int)($resource['buffer_after_minutes']??0).' minutes')->format('Y-m-d H:i:s');
        if($resource['availability_mode']==='scheduled'){
            if(substr($bufferStart,0,10)!==substr($bufferEnd,0,10))return ['available'=>false,'capacity'=>(int)$resource['capacity_units'],'allocated'=>0,'requested'=>$units,'buffered_starts_at'=>$bufferStart,'buffered_ends_at'=>$bufferEnd];
            $weekday=(int)(new \DateTimeImmutable($bufferStart))->format('N');
            $rule=(int)Database::scalar('SELECT COUNT(*) FROM resource_availability_rules WHERE resource_id=? AND tenant_id=? AND product_id=? AND weekday=? AND is_active=1 AND opens_at<=TIME(?) AND closes_at>=TIME(?)',[(int)$resource['id'],$context->tenantId,$context->productId,$weekday,$bufferStart,$bufferEnd]);
            if($rule===0)return ['available'=>false,'capacity'=>(int)$resource['capacity_units'],'allocated'=>0,'requested'=>$units,'buffered_starts_at'=>$bufferStart,'buffered_ends_at'=>$bufferEnd];
        }
        $blocked=(int)Database::scalar('SELECT COUNT(*) FROM resource_blackouts WHERE resource_id=? AND tenant_id=? AND product_id=? AND starts_at<? AND ends_at>? ',[(int)$resource['id'],$context->tenantId,$context->productId,$bufferEnd,$bufferStart]);
        $allocated=(int)Database::scalar(
            "SELECT COALESCE(SUM(br.capacity_units),0) FROM booking_resources br JOIN bookings b ON b.id=br.booking_id AND b.tenant_id=br.tenant_id AND b.product_id=br.product_id JOIN resources r ON r.id=br.resource_id AND r.tenant_id=br.tenant_id AND r.product_id=br.product_id LEFT JOIN resource_booking_policies p ON p.resource_id=r.id AND p.tenant_id=r.tenant_id AND p.product_id=r.product_id
             WHERE br.resource_id=? AND br.tenant_id=? AND br.product_id=? AND b.status IN ('pending','confirmed') AND DATE_SUB(b.starts_at,INTERVAL COALESCE(p.buffer_before_minutes,0) MINUTE)<? AND DATE_ADD(b.ends_at,INTERVAL COALESCE(p.buffer_after_minutes,0) MINUTE)>? AND (?=0 OR b.id<>?)",
            [(int)$resource['id'],$context->tenantId,$context->productId,$bufferEnd,$bufferStart,$excludeBookingId,$excludeBookingId]
        );
        return ['available'=>$blocked===0&&$allocated+$units<=(int)$resource['capacity_units'],'capacity'=>(int)$resource['capacity_units'],'allocated'=>$allocated,'requested'=>$units,'buffered_starts_at'=>$bufferStart,'buffered_ends_at'=>$bufferEnd];
    }

    private function resource(TenantContext $context,int $id,bool $lock): array
    {
        $sql='SELECT r.id,r.branch_id,r.resource_type,r.code,r.name,r.capacity_units,r.availability_mode,r.status,COALESCE(p.buffer_before_minutes,0) AS buffer_before_minutes,COALESCE(p.buffer_after_minutes,0) AS buffer_after_minutes FROM resources r LEFT JOIN resource_booking_policies p ON p.resource_id=r.id AND p.tenant_id=r.tenant_id AND p.product_id=r.product_id WHERE r.id=? AND r.tenant_id=? AND r.product_id=? AND r.branch_id IN (0,?)';
        if($lock)$sql.=' FOR UPDATE';
        $row=Database::one($sql,[$id,$context->tenantId,$context->productId,$context->branchId]);
        if(!$row)throw new \DomainException('Resource not found in current tenant, product and branch.');
        return $row;
    }
    private function range(string $from,string $to): array
    {
        foreach([$from,$to] as $value)if(!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',$value))throw new \InvalidArgumentException('Booking timestamps must use YYYY-MM-DD HH:MM:SS business-local format.');
        try{$a=new \DateTimeImmutable($from);$b=new \DateTimeImmutable($to);}catch(\Throwable){throw new \InvalidArgumentException('Invalid booking date range.');}
        if($b<=$a||$b->getTimestamp()-$a->getTimestamp()>366*86400)throw new \InvalidArgumentException('Booking range must be positive and no longer than one year.');
        return [$a->format('Y-m-d H:i:s'),$b->format('Y-m-d H:i:s')];
    }
    private function audit(TenantContext $context,string $event,int $id,array $payload): void
    {
        Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,$event,'booking',$id,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId]+$payload,JSON_THROW_ON_ERROR)]);
    }
    private function authorize(TenantContext $context,string $permission): void {(new ModuleAccessService())->requirePermission($context,'resource-booking-engine',$permission);}
}
