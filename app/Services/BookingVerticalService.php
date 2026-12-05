<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

/**
 * Product-specific adapters around the shared Resource/Booking engines.
 * This class stores scheduling facts only; it never creates payment or medical data.
 */
final class BookingVerticalService
{
    private const DEPARTURE_TRANSITIONS = [
        'scheduled'=>['closed','departed','canceled'],
        'closed'=>['scheduled','departed','canceled'],
        'departed'=>['completed'],
        'completed'=>[],
        'canceled'=>[],
    ];

    /** @return array<string,mixed> */
    public function dashboardDepartureWorkflowDefinition(TenantContext $context): array
    {
        $this->authorizeIndustry($context,'travel-agency','industry.travel-agency.view');
        $canManage = true;
        try {
            $this->authorizeIndustry($context,'travel-agency','industry.travel-agency.manage');
        } catch (\DomainException) {
            $canManage = false;
        }
        return [
            'industry'=>'travel-agency',
            'subject_type'=>'travel_departure',
            'statuses'=>array_keys(self::DEPARTURE_TRANSITIONS),
            'transitions'=>$canManage ? self::DEPARTURE_TRANSITIONS : [],
            'status_labels'=>[
                'scheduled'=>'زمان‌بندی‌شده','closed'=>'بسته‌شده','departed'=>'حرکت‌کرده',
                'completed'=>'تکمیل‌شده','canceled'=>'لغوشده',
            ],
            'can_manage'=>$canManage,
        ];
    }

    /** @return list<array<string,mixed>> */
    public function dashboardDepartures(TenantContext $context): array
    {
        $this->authorizeIndustry($context,'travel-agency','industry.travel-agency.view');
        return Database::all(
            "SELECT d.id,d.code,d.departure_at,d.arrival_at,d.capacity,d.status,t.title AS trip_title,
                    (SELECT COALESCE(SUM(b.capacity_units),0) FROM booking_resources b
                     JOIN bookings k ON k.id=b.booking_id
                     WHERE b.resource_id=d.resource_id AND b.tenant_id=d.tenant_id
                       AND b.product_id=d.product_id AND k.status IN ('pending','confirmed')) AS allocated_capacity
             FROM travel_departures d
             JOIN travel_trips t ON t.id=d.trip_id AND t.tenant_id=d.tenant_id
                AND t.product_id=d.product_id AND t.branch_id=d.branch_id
             WHERE d.tenant_id=? AND d.product_id=? AND d.branch_id=?
             ORDER BY d.departure_at,d.id DESC LIMIT 100",
            [$context->tenantId,$context->productId,$context->branchId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function dashboardDepartureResources(TenantContext $context): array
    {
        $this->authorizeIndustry($context,'travel-agency','industry.travel-agency.manage');
        return Database::all(
            "SELECT id,code,name,capacity_units FROM resources
             WHERE tenant_id=? AND product_id=? AND branch_id IN (0,?)
               AND resource_type='travel-departure' AND status='active'
             ORDER BY name,id LIMIT 200",
            [$context->tenantId,$context->productId,$context->branchId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function dashboardCustomers(TenantContext $context): array
    {
        $this->authorizeIndustry($context,'travel-agency','industry.travel-agency.manage');
        return Database::all(
            "SELECT id,display_name,phone FROM customer_profiles
             WHERE tenant_id=? AND product_id=? AND branch_id IN (0,?) AND status='active'
             ORDER BY display_name,id LIMIT 200",
            [$context->tenantId,$context->productId,$context->branchId]
        );
    }

    public function createClinicService(TenantContext $context,array $input): int
    {
        return $this->createAppointmentService($context,'clinic',$input);
    }

    public function createVeterinaryService(TenantContext $context,array $input): int
    {
        return $this->createAppointmentService($context,'veterinary',$input);
    }

    public function clinicServices(TenantContext $context): array
    {
        $this->authorizeIndustry($context,'clinic','industry.clinic.view');
        return Database::all("SELECT id,code,name,duration_minutes,required_skill_key,status FROM clinic_services WHERE tenant_id=? AND product_id=? AND branch_id IN (0,?) ORDER BY name,id",[$context->tenantId,$context->productId,$context->branchId]);
    }

    public function veterinaryServices(TenantContext $context): array
    {
        $this->authorizeIndustry($context,'veterinary','industry.veterinary.view');
        return Database::all("SELECT id,code,name,duration_minutes,required_skill_key,status FROM veterinary_services WHERE tenant_id=? AND product_id=? AND branch_id IN (0,?) ORDER BY name,id",[$context->tenantId,$context->productId,$context->branchId]);
    }

    public function createEventVenuePackage(TenantContext $context,array $input): int
    {
        $this->authorizeIndustry($context,'event-venue','industry.event-venue.manage');
        $code=strtoupper(trim((string)($input['code']??'')));$name=trim((string)($input['name']??''));$description=trim((string)($input['description']??''));
        $types=$this->resourceTypeList($input['required_resource_types']??['event-space']);
        if(!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,59}$/',$code)||$name===''||mb_strlen($name)>160||!in_array('event-space',$types,true)&&!in_array('venue',$types,true))throw new \InvalidArgumentException('Event package requires a valid code/name and event-space or venue Resource type.');
        return Database::insert('INSERT INTO event_venue_packages(tenant_id,product_id,branch_id,code,name,description,required_resource_types_json,created_by) VALUES(?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$code,$name,mb_substr($description,0,1000),json_encode($types,JSON_THROW_ON_ERROR),$context->userId]);
    }

    public function eventVenuePackages(TenantContext $context): array
    {
        $this->authorizeIndustry($context,'event-venue','industry.event-venue.view');
        return Database::all("SELECT id,code,name,description,required_resource_types_json,status FROM event_venue_packages WHERE tenant_id=? AND product_id=? AND branch_id IN (0,?) ORDER BY name,id",[$context->tenantId,$context->productId,$context->branchId]);
    }

    public function createPhotographyPackage(TenantContext $context,array $input): int
    {
        $this->authorizeIndustry($context,'photography','industry.photography.manage');
        $code=strtoupper(trim((string)($input['code']??'')));$name=trim((string)($input['name']??''));$description=trim((string)($input['description']??''));$duration=(int)($input['session_duration_minutes']??0);
        $types=$this->resourceTypeList($input['required_resource_types']??['studio','staff']);
        if(!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,59}$/',$code)||$name===''||mb_strlen($name)>160||$duration<5||$duration>720||!in_array('studio',$types,true)||!in_array('staff',$types,true))throw new \InvalidArgumentException('Photography package requires valid identity, duration, studio and staff Resources.');
        return Database::insert('INSERT INTO photography_packages(tenant_id,product_id,branch_id,code,name,description,session_duration_minutes,required_resource_types_json,created_by) VALUES(?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$code,$name,mb_substr($description,0,1000),$duration,json_encode($types,JSON_THROW_ON_ERROR),$context->userId]);
    }

    public function photographyPackages(TenantContext $context): array
    {
        $this->authorizeIndustry($context,'photography','industry.photography.view');
        return Database::all("SELECT id,code,name,description,session_duration_minutes,required_resource_types_json,status FROM photography_packages WHERE tenant_id=? AND product_id=? AND branch_id IN (0,?) ORDER BY name,id",[$context->tenantId,$context->productId,$context->branchId]);
    }

    public function registerHotelRoomProfile(TenantContext $context,int $resourceId,array $input): int
    {
        $this->authorizeIndustry($context,'hotel','industry.hotel.manage');
        $resource=Database::one("SELECT id,branch_id,capacity_units FROM resources WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND resource_type='hotel-room' AND status='active'",[$resourceId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$resource||(int)$resource['capacity_units']<1)throw new \DomainException('Register a valid active hotel-room Resource with positive occupancy capacity.');
        $roomType=trim((string)($input['room_type']??''));$beds=trim((string)($input['bed_configuration']??''));$floor=trim((string)($input['floor_label']??''));$amenities=$input['amenities']??[];
        if($roomType===''||mb_strlen($roomType)>80||mb_strlen($beds)>120||mb_strlen($floor)>40||!is_array($amenities)||count($amenities)>40)throw new \InvalidArgumentException('Room type and valid room profile metadata are required.');
        $normalized=[];foreach($amenities as $amenity){if(!is_string($amenity)||trim($amenity)===''||mb_strlen($amenity)>80)throw new \InvalidArgumentException('Invalid hotel room amenity.');$normalized[]=trim($amenity);}
        $existing=Database::one('SELECT id,room_type,bed_configuration,floor_label,amenities_json FROM hotel_room_profiles WHERE resource_id=? AND tenant_id=? AND product_id=?',[$resourceId,$context->tenantId,$context->productId]);
        $json=json_encode(array_values(array_unique($normalized)),JSON_THROW_ON_ERROR);
        if($existing){
            if($existing['room_type']!==$roomType||$existing['bed_configuration']!==$beds||$existing['floor_label']!==$floor||$existing['amenities_json']!==$json)throw new \DomainException('Room profile already exists; profile edits require a separate audited operation.');
            return (int)$existing['id'];
        }
        return Database::insert('INSERT INTO hotel_room_profiles(tenant_id,product_id,branch_id,resource_id,room_type,bed_configuration,floor_label,amenities_json,created_by) VALUES(?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,(int)$resource['branch_id'],$resourceId,$roomType,$beds,$floor,$json,$context->userId]);
    }

    public function hotelRoomProfile(TenantContext $context,int $resourceId): array
    {
        $this->authorizeIndustry($context,'hotel','industry.hotel.view');
        $this->hotelRoomResource($context,$resourceId);
        $profile=Database::one("SELECT id,resource_id,room_type,bed_configuration,floor_label,amenities_json,status FROM hotel_room_profiles WHERE resource_id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND status='active'",[$resourceId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$profile)throw new \DomainException('Hotel room profile not found.');
        return $profile;
    }

    private function createAppointmentService(TenantContext $context,string $industry,array $input): int
    {
        $this->authorizeIndustry($context,$industry,'industry.'.$industry.'.manage');
        $table=$industry==='clinic'?'clinic_services':'veterinary_services';
        $code=strtoupper(trim((string)($input['code']??'')));$name=trim((string)($input['name']??''));$duration=(int)($input['duration_minutes']??0);$skill=trim((string)($input['required_skill_key']??''));
        if(!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,59}$/',$code)||$name===''||mb_strlen($name)>160||$duration<5||$duration>480||mb_strlen($skill)>80||($skill!==''&&!preg_match('/^[a-z0-9._-]+$/',$skill)))throw new \InvalidArgumentException('Service code, name and a 5-480 minute duration are required.');
        return Database::insert('INSERT INTO '.$table.'(tenant_id,product_id,branch_id,code,name,duration_minutes,required_skill_key,created_by) VALUES(?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$code,$name,$duration,$skill,$context->userId]);
    }

    private function resourceTypeList(mixed $types): array
    {
        if(!is_array($types)||$types===[]||count($types)>12)throw new \InvalidArgumentException('A non-empty list of required Resource types is required.');
        $normalized=[];foreach($types as $type){if(!is_string($type)||!preg_match('/^[a-z][a-z0-9-]{1,39}$/',$type))throw new \InvalidArgumentException('Invalid required Resource type.');$normalized[]=$type;}
        return array_values(array_unique($normalized));
    }

    private function authorizeIndustry(TenantContext $context,string $industry,string $permission): void
    {
        $module=match($industry){'clinic'=>'clinic-operations','veterinary'=>'veterinary-operations','hotel'=>'hotel-operations','event-venue'=>'event-venue-operations','photography'=>'photography-operations','travel-agency'=>'travel-agency-operations',default=>'resource-booking-engine'};
        (new ModuleAccessService())->requirePermission($context,$module,$permission);
    }

    public function linkWorkflowBooking(TenantContext $context,int $recordId,array $input): array
    {
        $industry=(string)Database::scalar(
            'SELECT i.slug FROM saas_products p JOIN industries i ON i.id=p.industry_id WHERE p.id=?',
            [$context->productId]
        );
        if($industry==='travel-agency')throw new \DomainException('Travel bookings must reference a persisted Trip and Departure; use the travel departure booking endpoint.');
        $record=(new IndustryVerticalService())->detail($context,$recordId);
        if(in_array($industry,['clinic','veterinary','hotel','event-venue','photography'],true)){
            $customerId=(int)($input['customer_id']??0);
            $customer=$customerId>0?Database::one("SELECT id FROM customer_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND status='active'",[$customerId,$context->tenantId,$context->productId,$context->branchId]):null;
            if(!$customer)throw new \DomainException('An active CRM customer in the same product and branch is required before booking.');
        }
        $resources=$input['resources']??[];
        if(!is_array($resources)||$resources===[])throw new \InvalidArgumentException('At least one real Resource allocation is required.');
        $start=$this->dateTime((string)($input['starts_at']??''));
        $end=$this->dateTime((string)($input['ends_at']??''));
        if($end<=$start)throw new \InvalidArgumentException('Booking end must be after its start.');
        if($start<new \DateTimeImmutable())throw new \InvalidArgumentException('Booking must start in the future.');
        $resolved=[];
        foreach($resources as $allocation){
            if(!is_array($allocation))throw new \InvalidArgumentException('Invalid Resource allocation.');
            $resourceId=(int)($allocation['resource_id']??0);
            $resource=Database::one(
                'SELECT id,resource_type,code,name,capacity_units,status FROM resources WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?)',
                [$resourceId,$context->tenantId,$context->productId,$context->branchId]
            );
            if(!$resource||$resource['status']!=='active')throw new \DomainException('Every allocation must reference an active Resource in the current scope.');
            $resolved[]=$resource;
        }
        if(in_array($industry,['clinic','veterinary'],true)){
            $expectedStart=(string)$record['starts_at'];
            $duration=(int)$record['duration_minutes'];
            $expectedEnd=(new \DateTimeImmutable($expectedStart))->modify('+'.$duration.' minutes')->format('Y-m-d H:i:s');
            if($start->format('Y-m-d H:i:s')!==$expectedStart||$end->format('Y-m-d H:i:s')!==$expectedEnd)throw new \DomainException('Appointment booking window must exactly match the provider appointment duration.');
            $provider=trim((string)$record['provider_name']);
            $matches=array_filter($resolved,static fn(array $r):bool=>$r['resource_type']==='staff'&&mb_strtolower(trim((string)$r['name']))===mb_strtolower($provider));
            if(count($matches)!==1)throw new \DomainException('Clinic and veterinary appointments require the explicitly matching provider Staff Resource.');
            $profileId=$this->requireStaffProfile($context,(int)array_values($matches)[0]['id']);
            $serviceTable=$industry==='clinic'?'clinic_services':'veterinary_services';
            $service=Database::one("SELECT duration_minutes,required_skill_key FROM ".$serviceTable." WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND status='active'",[(int)($record['service_id']??0),$context->tenantId,$context->productId,$context->branchId]);
            if(!$service||(int)$service['duration_minutes']!==$duration)throw new \DomainException('Appointment must reference an active catalog service with the same configured duration.');
            if((string)$service['required_skill_key']!==''&&(int)Database::scalar('SELECT COUNT(*) FROM staff_skills WHERE tenant_id=? AND product_id=? AND staff_id=? AND skill_key=?',[$context->tenantId,$context->productId,$profileId,(string)$service['required_skill_key']])<1)throw new \DomainException('Assigned provider does not hold the service-required Staff skill.');
        }elseif($industry==='hotel'){
            if($start->format('Y-m-d H:i:s')!==(string)$record['starts_at']||$end->format('Y-m-d H:i:s')!==(string)$record['ends_at'])throw new \DomainException('Hotel booking interval must exactly match the stay interval.');
            $roomCode=strtoupper(trim((string)$record['room_code']));
            $matches=array_values(array_filter($resolved,static fn(array $r):bool=>$r['resource_type']==='hotel-room'&&strtoupper((string)$r['code'])===$roomCode));
            if(count($matches)!==1)throw new \DomainException('Hotel reservations require the matching hotel-room Resource, not a free-text room label.');
            $this->hotelRoomResource($context,(int)$matches[0]['id']);
            if((int)$record['guest_count']>(int)$matches[0]['capacity_units'])throw new \DomainException('Guest count exceeds the selected room Resource capacity.');
            $roomAllocation=array_values(array_filter($resources,static fn(array $allocation):bool=>(int)($allocation['resource_id']??0)===(int)$matches[0]['id']));
            if(count($roomAllocation)!==1||(int)($roomAllocation[0]['capacity_units']??0)!==(int)$record['guest_count'])throw new \DomainException('Hotel booking must reserve exactly the guest capacity units.');
            $housekeeping=Database::one('SELECT status FROM hotel_room_housekeeping WHERE resource_id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?)',[(int)$matches[0]['id'],$context->tenantId,$context->productId,$context->branchId]);
            if(!$housekeeping||!in_array($housekeeping['status'],['clean','inspected'],true))throw new \DomainException('Room must have an explicit clean or inspected housekeeping state before reservation.');
        }elseif($industry==='event-venue'){
            if($start->format('Y-m-d H:i:s')!==(string)$record['event_at']||empty($record['ends_at'])||$end->format('Y-m-d H:i:s')!==(string)$record['ends_at'])throw new \DomainException('Event booking requires an explicit event end time and matching booking interval.');
            $space=strtolower(trim((string)$record['space_name']));
            $matches=array_filter($resolved,static fn(array $r):bool=>in_array($r['resource_type'],['event-space','venue'],true)&&(strtolower((string)$r['name'])===$space||strtolower((string)$r['code'])===$space));
            if(count($matches)!==1)throw new \DomainException('Event booking requires the matching event-space Resource.');
            $spaceResource=array_values($matches)[0];
            $package=Database::one("SELECT required_resource_types_json FROM event_venue_packages WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND status='active'",[(int)($record['package_id']??0),$context->tenantId,$context->productId,$context->branchId]);
            if(!$package)throw new \DomainException('Event booking must reference an active venue package.');
            $requiredTypes=json_decode((string)$package['required_resource_types_json'],true,512,JSON_THROW_ON_ERROR);
            $resolvedTypes=array_values(array_unique(array_column($resolved,'resource_type')));
            foreach($requiredTypes as $requiredType){if(!in_array($requiredType,$resolvedTypes,true))throw new \DomainException('Event package required Resource type is missing: '.$requiredType);}
            foreach($resolved as $resource){if($resource['resource_type']==='staff')$this->requireStaffProfile($context,(int)$resource['id']);}
            if((int)$record['guest_count']>(int)$spaceResource['capacity_units'])throw new \DomainException('Guest count exceeds the event-space Resource capacity.');
            $spaceAllocation=array_values(array_filter($resources,static fn(array $allocation):bool=>(int)($allocation['resource_id']??0)===(int)$spaceResource['id']));
            if(count($spaceAllocation)!==1||(int)($spaceAllocation[0]['capacity_units']??0)!==(int)$record['guest_count'])throw new \DomainException('Event booking must reserve exactly the declared guest capacity.');
        }elseif($industry==='photography'){
            $duration=(int)($record['session_duration_minutes']??60);
            $expectedStart=(string)$record['session_at'];
            $expectedEnd=(new \DateTimeImmutable($expectedStart))->modify('+'.$duration.' minutes')->format('Y-m-d H:i:s');
            if($start->format('Y-m-d H:i:s')!==$expectedStart||$end->format('Y-m-d H:i:s')!==$expectedEnd)throw new \DomainException('Photography booking interval must match the configured session duration.');
            $package=Database::one("SELECT session_duration_minutes,required_resource_types_json FROM photography_packages WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND status='active'",[(int)($record['package_id']??0),$context->tenantId,$context->productId,$context->branchId]);
            if(!$package||(int)$package['session_duration_minutes']!==$duration)throw new \DomainException('Photography project must reference an active package with the same session duration.');
            $requiredTypes=json_decode((string)$package['required_resource_types_json'],true,512,JSON_THROW_ON_ERROR);
            $resolvedTypes=array_values(array_unique(array_column($resolved,'resource_type')));
            foreach($requiredTypes as $requiredType){if(!in_array($requiredType,$resolvedTypes,true))throw new \DomainException('Photography package required Resource type is missing: '.$requiredType);}
            foreach($resolved as $resource){if($resource['resource_type']==='staff')$this->requireStaffProfile($context,(int)$resource['id']);}
        }else{
            return (new IndustryVerticalService())->linkBooking($context,$recordId,$input);
        }
        return (new IndustryVerticalService())->linkBooking($context,$recordId,$input);
    }

    public function rescheduleWorkflowRecord(TenantContext $context,int $recordId,array $input): void
    {
        $industry=(string)Database::scalar('SELECT i.slug FROM saas_products p JOIN industries i ON i.id=p.industry_id WHERE p.id=?',[$context->productId]);
        $tables=['clinic'=>'clinic_appointments','veterinary'=>'veterinary_appointments','hotel'=>'hotel_reservations','event-venue'=>'event_bookings','photography'=>'photography_projects'];
        if(!isset($tables[$industry]))throw new \DomainException('This workflow type does not support shared booking rescheduling.');
        $record=(new IndustryVerticalService())->detail($context,$recordId);
        $allowedStatuses=['clinic'=>['scheduled','confirmed'],'veterinary'=>['scheduled','confirmed'],'hotel'=>['pending','confirmed'],'event-venue'=>['quoted','reserved','confirmed'],'photography'=>['booked','shooting','editing']];
        if(!in_array((string)$record['status'],$allowedStatuses[$industry]??[],true))throw new \DomainException('This workflow record cannot be rescheduled in its current state.');
        $start=$this->dateTime((string)($input['starts_at']??''));
        $end=$this->dateTime((string)($input['ends_at']??''));
        if($end<=$start)throw new \InvalidArgumentException('Booking end must be after its start.');
        if(in_array($industry,['clinic','veterinary'],true)){
            if($end->getTimestamp()-$start->getTimestamp()!==(int)$record['duration_minutes']*60)throw new \DomainException('Appointment duration cannot change during rescheduling.');
        }elseif($industry==='photography'){
            if($end->getTimestamp()-$start->getTimestamp()!==(int)$record['session_duration_minutes']*60)throw new \DomainException('Photography session duration cannot change during rescheduling.');
        }
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $table=$tables[$industry];
            $locked=Database::one('SELECT id FROM '.$table.' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$recordId,$context->tenantId,$context->productId,$context->branchId]);
            $link=Database::one('SELECT booking_id FROM industry_record_links WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND record_id=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$industry,$recordId]);
            $bookingId=(int)($link['booking_id']??0);
            if(!$locked||$bookingId<1)throw new \DomainException('A scoped shared Booking is required before rescheduling.');
            if($industry==='hotel'){
                $room=Database::one("SELECT r.id FROM booking_resources br JOIN resources r ON r.id=br.resource_id WHERE br.booking_id=? AND r.resource_type='hotel-room' AND br.tenant_id=? AND br.product_id=?",[$bookingId,$context->tenantId,$context->productId]);
                $housekeeping=$room?Database::one('SELECT status FROM hotel_room_housekeeping WHERE resource_id=? AND tenant_id=? AND product_id=?',[(int)$room['id'],$context->tenantId,$context->productId]):null;
                if(!$housekeeping||!in_array($housekeeping['status'],['clean','inspected'],true))throw new \DomainException('Hotel room must be clean or inspected before rescheduling a stay.');
            }
            (new ResourceBookingService())->rescheduleBooking($context,$bookingId,$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s'));
            if($industry==='hotel')Database::run('UPDATE hotel_reservations SET starts_at=?,ends_at=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s'),$recordId,$context->tenantId,$context->productId,$context->branchId]);
            elseif($industry==='event-venue')Database::run('UPDATE event_bookings SET event_at=?,ends_at=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s'),$recordId,$context->tenantId,$context->productId,$context->branchId]);
            elseif($industry==='photography')Database::run('UPDATE photography_projects SET session_at=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$start->format('Y-m-d H:i:s'),$recordId,$context->tenantId,$context->productId,$context->branchId]);
            else Database::run('UPDATE '.$table.' SET starts_at=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$start->format('Y-m-d H:i:s'),$recordId,$context->tenantId,$context->productId,$context->branchId]);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'industry.workflow.rescheduled',$table,$recordId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'booking_id'=>$bookingId,'starts_at'=>$start->format('Y-m-d H:i:s'),'ends_at'=>$end->format('Y-m-d H:i:s')],JSON_THROW_ON_ERROR)]);
            (new WorkflowReportingService())->recordTransition($context,$table,$recordId,'rescheduled',(string)($record['starts_at']??$record['event_at']??$record['session_at']??''),$start->format('Y-m-d H:i:s'),'');
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function createTrip(TenantContext $context,array $input): int
    {
        $this->authorize($context,'industry.travel-agency.manage');
        $code=strtoupper(trim((string)($input['code']??'')));
        $title=trim((string)($input['title']??''));
        $description=mb_substr(trim((string)($input['description']??'')),0,1000);
        if(!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,59}$/',$code)||$title===''||mb_strlen($title)>160)throw new \InvalidArgumentException('Trip code and title are required.');
        return Database::insert('INSERT INTO travel_trips(tenant_id,product_id,branch_id,code,title,description,status,created_by) VALUES(?,?,?,?,?,?,\'active\',?)',[$context->tenantId,$context->productId,$context->branchId,$code,$title,$description,$context->userId]);
    }

    public function trips(TenantContext $context): array
    {
        $this->authorize($context,'industry.travel-agency.view');
        return Database::all('SELECT id,code,title,description,status,created_at FROM travel_trips WHERE tenant_id=? AND product_id=? AND branch_id=? ORDER BY id DESC LIMIT 100',[$context->tenantId,$context->productId,$context->branchId]);
    }

    public function createDeparture(TenantContext $context,int $tripId,array $input): int
    {
        $this->authorize($context,'industry.travel-agency.manage');
        $code=strtoupper(trim((string)($input['code']??'')));
        $resourceId=(int)($input['resource_id']??0);
        $start=$this->dateTime((string)($input['departure_at']??''));
        $end=$this->dateTime((string)($input['arrival_at']??''));
        $capacity=(int)($input['capacity']??0);
        if(!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,59}$/',$code)||$resourceId<1||$capacity<1||$capacity>10000||$end<=$start)throw new \InvalidArgumentException('Departure code, valid interval, capacity and a real Resource are required.');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $trip=Database::one("SELECT id,title FROM travel_trips WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='active' FOR UPDATE",[$tripId,$context->tenantId,$context->productId,$context->branchId]);
            $resource=Database::one("SELECT id,capacity_units,status,resource_type FROM resources WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) FOR UPDATE",[$resourceId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$trip||!$resource||$resource['status']!=='active'||$resource['resource_type']!=='travel-departure'||(int)$resource['capacity_units']!==$capacity)throw new \DomainException('Departure must use an active travel-departure Resource with exactly the configured capacity.');
            $id=Database::insert('INSERT INTO travel_departures(tenant_id,product_id,branch_id,trip_id,resource_id,code,departure_at,arrival_at,capacity,created_by) VALUES(?,?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$tripId,$resourceId,$code,$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s'),$capacity,$context->userId]);
            $pdo->commit();return $id;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function departures(TenantContext $context,int $tripId): array
    {
        $this->authorize($context,'industry.travel-agency.view');
        if(!Database::scalar('SELECT id FROM travel_trips WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$tripId,$context->tenantId,$context->productId,$context->branchId]))throw new \DomainException('Trip not found in current scope.');
        return Database::all('SELECT d.id,d.code,d.departure_at,d.arrival_at,d.capacity,d.status,r.code AS resource_code,r.name AS resource_name,(SELECT COALESCE(SUM(b.capacity_units),0) FROM booking_resources b JOIN bookings k ON k.id=b.booking_id WHERE b.resource_id=d.resource_id AND b.tenant_id=d.tenant_id AND b.product_id=d.product_id AND k.status IN (\'pending\',\'confirmed\')) AS allocated_capacity FROM travel_departures d JOIN resources r ON r.id=d.resource_id WHERE d.trip_id=? AND d.tenant_id=? AND d.product_id=? AND d.branch_id=? ORDER BY d.departure_at,d.id',[$tripId,$context->tenantId,$context->productId,$context->branchId]);
    }

    public function manifest(TenantContext $context,int $departureId): array
    {
        $this->authorize($context,'industry.travel-agency.view');
        $departure=Database::one('SELECT d.id,d.code,d.departure_at,d.arrival_at,d.capacity,d.status,t.code AS trip_code,t.title AS trip_title FROM travel_departures d JOIN travel_trips t ON t.id=d.trip_id WHERE d.id=? AND d.tenant_id=? AND d.product_id=? AND d.branch_id=?',[$departureId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$departure)throw new \DomainException('Departure not found in current scope.');
        $passengers=Database::all("SELECT id,code,lead_name,contact_phone,passenger_count,status,created_at FROM travel_bookings WHERE departure_id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status<>'canceled' ORDER BY id",[$departureId,$context->tenantId,$context->productId,$context->branchId]);
        $allocated=array_sum(array_map(static fn(array $row):int=>(int)$row['passenger_count'],$passengers));
        return ['departure'=>$departure,'passengers'=>$passengers,'allocated_capacity'=>$allocated,'remaining_capacity'=>max(0,(int)$departure['capacity']-$allocated)];
    }

    public function bookDeparture(TenantContext $context,int $departureId,array $input): array
    {
        $this->authorize($context,'industry.travel-agency.manage');
        $lead=trim((string)($input['lead_name']??''));
        $phone=trim((string)($input['contact_phone']??''));
        $passengers=(int)($input['passenger_count']??1);
        $key=trim((string)($input['idempotency_key']??''));
        $code=strtoupper(trim((string)($input['code']??'')));
        $customerId=(int)($input['customer_id']??0);
        if($lead===''||mb_strlen($lead)>160||mb_strlen($phone)>20||$passengers<1||$passengers>10000||$customerId<1||!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,59}$/',$code)||!preg_match('/^[A-Za-z0-9._:-]{8,100}$/',$key))throw new \InvalidArgumentException('Passenger identity, active CRM customer, booking code, passenger count and idempotency key are required.');
        $hash=hash('sha256',json_encode([$departureId,$lead,$phone,$passengers,$customerId],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $departure=Database::one("SELECT d.*,t.title AS trip_title,r.id AS scoped_resource_id FROM travel_departures d JOIN travel_trips t ON t.id=d.trip_id AND t.tenant_id=d.tenant_id AND t.product_id=d.product_id AND t.branch_id=d.branch_id JOIN resources r ON r.id=d.resource_id AND r.tenant_id=d.tenant_id AND r.product_id=d.product_id WHERE d.id=? AND d.tenant_id=? AND d.product_id=? AND d.branch_id=? AND d.status='scheduled' AND t.status='active' FOR UPDATE",[$departureId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$departure)throw new \DomainException('Departure is not bookable in the current scope.');
            $customer=Database::one("SELECT id,display_name,phone FROM customer_profiles WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND status='active' FOR UPDATE",[$customerId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$customer||mb_strtolower(trim((string)$customer['display_name']))!==mb_strtolower($lead)||((string)$customer['phone']!==''&&$phone!==''&&(string)$customer['phone']!==$phone))throw new \DomainException('Travel lead identity must match the active CRM customer record.');
            $existing=Database::one('SELECT id,request_hash,booking_id FROM travel_bookings WHERE tenant_id=? AND product_id=? AND branch_id=? AND idempotency_key=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$key]);
            if($existing){
                if(!hash_equals((string)$existing['request_hash'],$hash))throw new \DomainException('Travel booking idempotency key was reused with a different payload.');
                $pdo->commit();return ['booking_id'=>(int)$existing['id'],'shared_booking_id'=>(int)$existing['booking_id'],'idempotent_replay'=>true];
            }
            $sharedBookingId=(new ResourceBookingService())->createBooking($context,[
                'code'=>$code,'title'=>mb_substr((string)$departure['trip_title'].' - '.$lead,0,180),
                'starts_at'=>(string)$departure['departure_at'],'ends_at'=>(string)$departure['arrival_at'],
                'idempotency_key'=>'travel-departure:'.$context->productId.':'.$key,
                'customer_id'=>$customerId>0?$customerId:null,
                'resources'=>[['resource_id'=>(int)$departure['resource_id'],'capacity_units'=>$passengers]],
            ]);
            $id=Database::insert('INSERT INTO travel_bookings(tenant_id,product_id,branch_id,departure_id,booking_id,idempotency_key,request_hash,code,trip_name,lead_name,contact_phone,departure_at,capacity,passenger_count,total_price,status,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,0,\'confirmed\',?)',[$context->tenantId,$context->productId,$context->branchId,$departureId,$sharedBookingId,$key,$hash,$code,$departure['trip_title'],$lead,$phone,$departure['departure_at'],$departure['capacity'],$passengers,$context->userId]);
            $pdo->commit();return ['booking_id'=>$id,'shared_booking_id'=>$sharedBookingId,'idempotent_replay'=>false];
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function rescheduleDeparture(TenantContext $context,int $departureId,string $departureAt,string $arrivalAt): void
    {
        $this->authorizeIndustry($context,'travel-agency','industry.travel-agency.manage');
        $start=$this->dateTime($departureAt);$end=$this->dateTime($arrivalAt);
        if($start<new \DateTimeImmutable()||$end<=$start)throw new \InvalidArgumentException('Departure must be in the future and arrival must follow departure.');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $departure=Database::one('SELECT id,status,departure_at,arrival_at FROM travel_departures WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$departureId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$departure||!in_array($departure['status'],['scheduled','closed'],true))throw new \DomainException('Only scheduled or closed departures can be rescheduled.');
            $active=(int)Database::scalar("SELECT COUNT(*) FROM travel_bookings WHERE departure_id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status IN ('confirmed','paid')",[$departureId,$context->tenantId,$context->productId,$context->branchId]);
            if($active>0)throw new \DomainException('Departure cannot move while confirmed/paid passenger bookings exist.');
            $from=(string)$departure['departure_at'];$to=$start->format('Y-m-d H:i:s');
            Database::run('UPDATE travel_departures SET departure_at=?,arrival_at=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$to,$end->format('Y-m-d H:i:s'),$departureId,$context->tenantId,$context->productId,$context->branchId]);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'travel.departure.rescheduled','travel_departure',$departureId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'from'=>$from,'to'=>$to,'arrival_at'=>$end->format('Y-m-d H:i:s')],JSON_THROW_ON_ERROR)]);
            (new WorkflowReportingService())->recordTransition($context,'travel_departure',$departureId,'rescheduled',$from,$to,'');
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function transitionDeparture(TenantContext $context,int $departureId,string $nextStatus,string $reason=''): void
    {
        $this->authorize($context,'industry.travel-agency.manage');
        $allowed=self::DEPARTURE_TRANSITIONS;
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $departure=Database::one('SELECT id,status FROM travel_departures WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$departureId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$departure)throw new \DomainException('Departure not found in current scope.');
            $current=(string)$departure['status'];
            if($current===$nextStatus){$pdo->commit();return;}
            if(!in_array($nextStatus,$allowed[$current]??[],true))throw new \DomainException('Invalid departure lifecycle transition.');
            $active=Database::all("SELECT id,booking_id,status FROM travel_bookings WHERE departure_id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status IN ('confirmed','paid') ORDER BY id FOR UPDATE",[$departureId,$context->tenantId,$context->productId,$context->branchId]);
            if($nextStatus==='canceled'&&$active!==[])throw new \DomainException('Cancel or resolve every confirmed/paid passenger booking before canceling the departure.');
            if($nextStatus==='completed'){
                foreach($active as $passengerBooking){
                    if($passengerBooking['status']==='paid')throw new \DomainException('Paid passenger bookings require the approved Financial Engine settlement policy before departure completion.');
                    (new ResourceBookingService())->transitionBooking($context,(int)$passengerBooking['booking_id'],'completed','Departure completed: '.$reason);
                    Database::run("UPDATE travel_bookings SET status='completed' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?",[(int)$passengerBooking['id'],$context->tenantId,$context->productId,$context->branchId]);
                }
            }
            Database::run('UPDATE travel_departures SET status=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$nextStatus,$departureId,$context->tenantId,$context->productId,$context->branchId]);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'travel.departure.transition','travel_departure',$departureId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'from'=>$current,'to'=>$nextStatus,'reason'=>mb_substr(trim($reason),0,255)],JSON_THROW_ON_ERROR)]);
            (new WorkflowReportingService())->recordTransition($context,'travel_departure',$departureId,'status.changed',$current,$nextStatus,$reason);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function cancelDepartureBooking(TenantContext $context,int $bookingId,string $reason=''): void
    {
        $this->authorize($context,'industry.travel-agency.manage');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $booking=Database::one("SELECT id,status,booking_id FROM travel_bookings WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE",[$bookingId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$booking)throw new \DomainException('Travel booking not found in current scope.');
            if($booking['status']==='canceled'){$pdo->commit();return;}
            if($booking['status']!=='confirmed')throw new \DomainException('Only confirmed travel bookings can be canceled without a financial policy decision.');
            (new ResourceBookingService())->transitionBooking($context,(int)$booking['booking_id'],'canceled',$reason);
            Database::run("UPDATE travel_bookings SET status='canceled' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?",[$bookingId,$context->tenantId,$context->productId,$context->branchId]);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function housekeeping(TenantContext $context,int $resourceId): array
    {
        $this->authorize($context,'industry.hotel.view');
        $resource=$this->hotelRoomResource($context,$resourceId);
        return Database::one('SELECT id,resource_id,status,note,updated_by,updated_at FROM hotel_room_housekeeping WHERE resource_id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?)',[$resourceId,$context->tenantId,$context->productId,$context->branchId])??['resource_id'=>$resourceId,'status'=>'not_set','note'=>''];
    }

    public function setHousekeeping(TenantContext $context,int $resourceId,string $next,string $note=''): void
    {
        $this->authorize($context,'industry.hotel.manage');
        $roomResource=$this->hotelRoomResource($context,$resourceId);
        $housekeepingBranch=(int)$roomResource['branch_id'];
        $allowed=['not_set'=>['clean','dirty','out_of_service'],'clean'=>['dirty','out_of_service'],'dirty'=>['cleaning','out_of_service'],'cleaning'=>['inspected','dirty','out_of_service'],'inspected'=>['clean','dirty','out_of_service'],'out_of_service'=>['dirty','cleaning']];
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $current=Database::one('SELECT status FROM hotel_room_housekeeping WHERE resource_id=? AND tenant_id=? AND product_id=? FOR UPDATE',[$resourceId,$context->tenantId,$context->productId]);
            $from=(string)($current['status']??'not_set');
            if($from===$next){$pdo->commit();return;}
            if(!in_array($next,$allowed[$from]??[],true))throw new \DomainException('Invalid housekeeping state transition.');
            if($next==='dirty'||$next==='out_of_service'){
                $occupied=(int)Database::scalar("SELECT COUNT(*) FROM hotel_reservations WHERE tenant_id=? AND product_id=? AND branch_id=? AND room_code=(SELECT code FROM resources WHERE id=?) AND status='checked_in'",[$context->tenantId,$context->productId,$context->branchId,$resourceId]);
                if($occupied>0)throw new \DomainException('An occupied room cannot be marked dirty or out of service.');
            }
            Database::run('INSERT INTO hotel_room_housekeeping(tenant_id,product_id,branch_id,resource_id,status,note,updated_by) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),note=VALUES(note),updated_by=VALUES(updated_by),updated_at=NOW()',[$context->tenantId,$context->productId,$housekeepingBranch,$resourceId,$next,mb_substr(trim($note),0,255),$context->userId]);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'hotel.housekeeping.transition','hotel_room_resource',$resourceId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'from'=>$from,'to'=>$next],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function assertRoomReadyForCheckIn(TenantContext $context,int $reservationId): void
    {
        $link=Database::one("SELECT booking_id FROM industry_record_links WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='hotel' AND record_id=?",[$context->tenantId,$context->productId,$context->branchId,$reservationId]);
        $bookingId=(int)($link['booking_id']??0);
        if($bookingId<1)throw new \DomainException('Hotel check-in requires a linked shared Booking.');
        $room=Database::one("SELECT r.id,r.branch_id FROM booking_resources br JOIN resources r ON r.id=br.resource_id WHERE br.booking_id=? AND br.tenant_id=? AND br.product_id=? AND r.resource_type='hotel-room' FOR UPDATE",[$bookingId,$context->tenantId,$context->productId]);
        $housekeeping=$room?Database::one('SELECT status FROM hotel_room_housekeeping WHERE resource_id=? AND tenant_id=? AND product_id=? FOR UPDATE',[(int)$room['id'],$context->tenantId,$context->productId]):null;
        if(!$room||!$housekeeping||!in_array($housekeeping['status'],['clean','inspected'],true))throw new \DomainException('Hotel room must remain clean or inspected at check-in time.');
    }

    public function markRoomDirtyAfterCheckout(TenantContext $context,int $reservationId): void
    {
        $link=Database::one("SELECT booking_id FROM industry_record_links WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='hotel' AND record_id=?",[$context->tenantId,$context->productId,$context->branchId,$reservationId]);
        $bookingId=(int)($link['booking_id']??0);
        if($bookingId<1)return;
        $room=Database::one("SELECT r.id,r.branch_id FROM booking_resources br JOIN resources r ON r.id=br.resource_id WHERE br.booking_id=? AND br.tenant_id=? AND br.product_id=? AND r.resource_type='hotel-room' FOR UPDATE",[$bookingId,$context->tenantId,$context->productId]);
        if(!$room)return;
        $current=Database::one('SELECT status FROM hotel_room_housekeeping WHERE resource_id=? AND tenant_id=? AND product_id=? FOR UPDATE',[(int)$room['id'],$context->tenantId,$context->productId]);
        if(($current['status']??'')==='out_of_service')return;
        Database::run("INSERT INTO hotel_room_housekeeping(tenant_id,product_id,branch_id,resource_id,status,note,updated_by) VALUES(?,?,?,?,'dirty','Automatically marked dirty after guest checkout',?) ON DUPLICATE KEY UPDATE status='dirty',note=VALUES(note),updated_by=VALUES(updated_by),updated_at=NOW()",[$context->tenantId,$context->productId,(int)$room['branch_id'],(int)$room['id'],$context->userId]);
        Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'hotel.housekeeping.checkout_dirty','hotel_reservation',$reservationId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'resource_id'=>(int)$room['id']],JSON_THROW_ON_ERROR)]);
    }

    private function requireStaffProfile(TenantContext $context,int $resourceId): int
    {
        $profile=Database::one("SELECT p.id FROM staff_profiles p JOIN resources r ON r.id=p.resource_id WHERE p.resource_id=? AND p.tenant_id=? AND p.product_id=? AND p.branch_id IN (0,?) AND p.status='active' AND r.status='active' AND r.resource_type='staff' AND r.availability_mode='scheduled'",[$resourceId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$profile)throw new \DomainException('Provider/photographer must use an active shared Staff profile with scheduled Resource availability.');
        return (int)$profile['id'];
    }

    private function hotelRoomResource(TenantContext $context,int $resourceId): array
    {
        $resource=Database::one("SELECT id,code,name,branch_id FROM resources WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND resource_type='hotel-room' AND status='active'",[$resourceId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$resource)throw new \DomainException('Active hotel-room Resource not found in current scope.');
        $profile=Database::one("SELECT id,room_type,bed_configuration,floor_label,amenities_json FROM hotel_room_profiles WHERE resource_id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND status='active'",[$resourceId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$profile)throw new \DomainException('Hotel room Resource must have an active room type/profile before booking or housekeeping.');
        $resource['room_profile_id']=(int)$profile['id'];
        $resource['room_type']=(string)$profile['room_type'];
        $resource['bed_configuration']=(string)$profile['bed_configuration'];
        $resource['floor_label']=(string)$profile['floor_label'];
        $resource['amenities_json']=(string)$profile['amenities_json'];
        return $resource;
    }

    private function authorize(TenantContext $context,string $permission): void
    {
        $module=str_starts_with($permission,'industry.travel-agency.')?'travel-agency-operations':(str_starts_with($permission,'industry.hotel.')?'hotel-operations':'resource-booking-engine');
        (new ModuleAccessService())->requirePermission($context,$module,$permission);
    }

    private function dateTime(string $value): \DateTimeImmutable
    {
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value);
        $errors=\DateTimeImmutable::getLastErrors();
        if(!$date||($errors!==false&&($errors['warning_count']>0||$errors['error_count']>0))||$date->format('Y-m-d H:i:s')!==$value)throw new \InvalidArgumentException('Date/time must use YYYY-MM-DD HH:MM:SS business-local format.');
        return $date;
    }
}
