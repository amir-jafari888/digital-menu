<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

final class EducationService
{
    public function students(TenantContext $context,string $search=''): array
    {
        $this->authorize($context,'education.students.view');
        $search=mb_substr(trim($search),0,80);
        $like='%'.$search.'%';
        return Database::all(
            'SELECT id,student_code,full_name,phone,email,status,branch_id,created_at
             FROM education_students
             WHERE tenant_id=? AND product_id=? AND branch_id IN (0,?)
               AND (? = \'%%\' OR full_name LIKE ? OR phone LIKE ? OR student_code LIKE ?)
             ORDER BY full_name,id LIMIT 200',
            [$context->tenantId,$context->productId,$context->branchId,$search===''?'%%':$like,$like,$like,$like]
        );
    }

    public function createStudent(TenantContext $context,array $input): int
    {
        $this->authorize($context,'education.students.manage');
        $name=trim((string)($input['full_name']??''));
        $code=trim((string)($input['student_code']??''));
        $phone=trim((string)($input['phone']??''));
        $email=trim((string)($input['email']??''));
        if($name===''||mb_strlen($name)>160||mb_strlen($code)>60||mb_strlen($phone)>20||mb_strlen($email)>190){
            throw new \InvalidArgumentException('Invalid student details.');
        }
        if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new \InvalidArgumentException('Invalid student email.');
        $pdo=Database::pdo();
        $pdo->beginTransaction();
        try {
            $id=Database::insert(
                'INSERT INTO education_students(tenant_id,product_id,branch_id,student_code,full_name,phone,email,created_by)
                 VALUES(?,?,?,?,?,?,?,?)',
                [$context->tenantId,$context->productId,$context->branchId,$code!==''?$code:null,$name,$phone,$email!==''?$email:null,$context->userId]
            );
            Database::run(
                'INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',
                [$context->tenantId,$context->userId,'education.student.created','education_student',$id,
                    json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId],JSON_THROW_ON_ERROR)]
            );
            $pdo->commit();
            return $id;
        } catch (\Throwable $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $e;
        }
    }

    public function updateStudent(TenantContext $context, int $studentId, array $input): void
    {
        $this->authorize($context, 'education.students.manage');
        if ($studentId < 1) throw new \InvalidArgumentException('Invalid student identifier.');
        $name = trim((string) ($input['full_name'] ?? ''));
        $code = trim((string) ($input['student_code'] ?? ''));
        $phone = trim((string) ($input['phone'] ?? ''));
        $email = trim((string) ($input['email'] ?? ''));
        if ($name === '' || mb_strlen($name) > 160 || mb_strlen($code) > 60 || mb_strlen($phone) > 20 || mb_strlen($email) > 190) {
            throw new \InvalidArgumentException('Invalid student details.');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Invalid student email.');
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $existing = Database::one(
                "SELECT id FROM education_students WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status<>'archived' LIMIT 1 FOR UPDATE",
                [$studentId, $context->tenantId, $context->productId, $context->branchId]
            );
            if (!$existing) throw new \DomainException('Student not found in the selected branch.');
            Database::run(
                "UPDATE education_students SET student_code=?,full_name=?,phone=?,email=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status<>'archived'",
                [$code !== '' ? $code : null, $name, $phone, $email !== '' ? $email : null, $studentId, $context->tenantId, $context->productId, $context->branchId]
            );
            Database::run(
                'INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',
                [$context->tenantId, $context->userId, 'education.student.updated', 'education_student', $studentId,
                    json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'changed_fields'=>['student_code','full_name','phone','email']], JSON_THROW_ON_ERROR)]
            );
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** Soft-delete only: enrolled students and historical references remain intact. */
    public function archiveStudent(TenantContext $context, int $studentId): void
    {
        $this->authorize($context, 'education.students.manage');
        if ($studentId < 1) throw new \InvalidArgumentException('Invalid student identifier.');
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $existing = Database::one(
                "SELECT id FROM education_students WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status<>'archived' LIMIT 1 FOR UPDATE",
                [$studentId, $context->tenantId, $context->productId, $context->branchId]
            );
            if (!$existing) throw new \DomainException('Student not found in the selected branch.');
            Database::run(
                "UPDATE education_students SET status='archived' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status<>'archived'",
                [$studentId, $context->tenantId, $context->productId, $context->branchId]
            );
            Database::run(
                'INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',
                [$context->tenantId, $context->userId, 'education.student.archived', 'education_student', $studentId,
                    json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'preserves_enrollments'=>true], JSON_THROW_ON_ERROR)]
            );
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public function courses(TenantContext $context): array
    {
        $this->authorize($context,'education.courses.view');
        return Database::all(
            'SELECT id,code,title,description,duration_weeks,price,status,created_at
             FROM education_courses WHERE tenant_id=? AND product_id=? AND status<>\'archived\'
             ORDER BY title,id',
            [$context->tenantId,$context->productId]
        );
    }

    public function createCourse(TenantContext $context,array $input): int
    {
        $this->authorize($context,'education.courses.manage');
        $code=strtolower(trim((string)($input['code']??'')));
        $title=trim((string)($input['title']??''));
        $description=mb_substr(trim((string)($input['description']??'')),0,1000);
        $weeks=(int)($input['duration_weeks']??1);
        $price=(int)($input['price']??0);
        if(!preg_match('/^[a-z0-9][a-z0-9._-]{1,59}$/',$code)||$title===''||mb_strlen($title)>160||$weeks<1||$weeks>520||$price<0){
            throw new \InvalidArgumentException('Invalid course details.');
        }
        return Database::insert(
            'INSERT INTO education_courses(tenant_id,product_id,code,title,description,duration_weeks,price,created_by)
             VALUES(?,?,?,?,?,?,?,?)',
            [$context->tenantId,$context->productId,$code,$title,$description,$weeks,$price,$context->userId]
        );
    }

    public function classes(TenantContext $context): array
    {
        $this->authorize($context,'education.classes.view');
        return Database::all(
            'SELECT cl.id,cl.course_id,co.title AS course_title,cl.title,cl.instructor_name,cl.starts_at,cl.ends_at,
                    cl.capacity,cl.status,cl.classroom_resource_id,cl.instructor_resource_id,cl.booking_id,
                    (SELECT COUNT(*) FROM education_enrollments e WHERE e.class_id=cl.id AND e.status=\'active\') AS enrolled_count
             FROM education_classes cl JOIN education_courses co ON co.id=cl.course_id
             WHERE cl.tenant_id=? AND cl.product_id=? AND cl.branch_id=?
             ORDER BY cl.starts_at,cl.id',
            [$context->tenantId,$context->productId,$context->branchId]
        );
    }

    public function createClass(TenantContext $context,array $input): int
    {
        $this->authorize($context,'education.classes.manage');
        $courseId=(int)($input['course_id']??0);
        $title=trim((string)($input['title']??''));
        $instructor=trim((string)($input['instructor_name']??''));
        $starts=$this->dateTime((string)($input['starts_at']??''));
        $ends=$this->dateTime((string)($input['ends_at']??''));
        $capacity=(int)($input['capacity']??1);
        if($courseId<1||$title===''||mb_strlen($title)>160||mb_strlen($instructor)>120||$ends<=$starts||$capacity<1||$capacity>500){
            throw new \InvalidArgumentException('Invalid class details.');
        }
        if(!Database::scalar(
            "SELECT id FROM education_courses WHERE id=? AND tenant_id=? AND product_id=? AND status='published'",
            [$courseId,$context->tenantId,$context->productId]
        ))throw new \DomainException('Published course not found in this product.');
        return Database::insert(
            "INSERT INTO education_classes
                (tenant_id,product_id,branch_id,course_id,title,instructor_name,starts_at,ends_at,capacity,status,created_by)
             VALUES(?,?,?,?,?,?,?,?,?,'open',?)",
            [$context->tenantId,$context->productId,$context->branchId,$courseId,$title,$instructor,$starts->format('Y-m-d H:i:s'),$ends->format('Y-m-d H:i:s'),$capacity,$context->userId]
        );
    }

    public function setCourseStatus(TenantContext $context,int $courseId,string $status): void
    {
        $this->authorize($context,'education.courses.manage');
        if(!in_array($status,['draft','published','archived'],true))throw new \InvalidArgumentException('Invalid course status.');
        $course=Database::one(
            'SELECT id,status FROM education_courses WHERE id=? AND tenant_id=? AND product_id=?',
            [$courseId,$context->tenantId,$context->productId]
        );
        if(!$course)throw new \DomainException('Course not found in selected product.');
        if($course['status']==='archived'&&$status!=='archived')throw new \DomainException('Archived courses cannot be reopened.');
        if($status==='archived'&&(int)Database::scalar(
            "SELECT COUNT(*) FROM education_classes WHERE course_id=? AND status IN ('open','in_progress')",
            [$courseId]
        )>0)throw new \DomainException('A course with active classes cannot be archived.');
        Database::run(
            'UPDATE education_courses SET status=? WHERE id=? AND tenant_id=? AND product_id=?',
            [$status,$courseId,$context->tenantId,$context->productId]
        );
    }

    public function linkStudentCustomer(TenantContext $context,int $studentId,int $customerId): array
    {
        $this->authorize($context,'education.students.manage');
        return (new CustomerCRMService())->linkOperationalAggregate($context,'education_student',$studentId,$customerId);
    }

    public function enroll(TenantContext $context,int $classId,int $studentId): int
    {
        $this->authorize($context,'education.classes.manage');
        $pdo=Database::pdo();
        $pdo->beginTransaction();
        try{
            $class=Database::one(
                "SELECT id,capacity,status,booking_id FROM education_classes
                 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE",
                [$classId,$context->tenantId,$context->productId,$context->branchId]
            );
            if(!$class||$class['status']!=='open'||(int)($class['booking_id']??0)<1)throw new \DomainException('Class must be open and linked to classroom/instructor Resources before enrollment.');
            $student=Database::one(
                "SELECT id FROM education_students
                 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) AND status='active'",
                [$studentId,$context->tenantId,$context->productId,$context->branchId]
            );
            if(!$student)throw new \DomainException('Active student not found in this product and branch.');
            $customerLink=Database::one("SELECT customer_profile_id FROM industry_record_links WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='education-student' AND record_id=? FOR UPDATE",[$context->tenantId,$context->productId,$context->branchId,$studentId]);
            if((int)($customerLink['customer_profile_id']??0)<1)throw new \DomainException('Student must be linked to an active CRM customer before enrollment.');
            $existing=Database::one('SELECT id,status FROM education_enrollments WHERE class_id=? AND student_id=? FOR UPDATE',[$classId,$studentId]);
            if($existing&&$existing['status']==='active'){$pdo->commit();return (int)$existing['id'];}
            $count=(int)Database::scalar("SELECT COUNT(*) FROM education_enrollments WHERE class_id=? AND status='active'",[$classId]);
            if($count>=(int)$class['capacity'])throw new \DomainException('Class capacity has been reached.');
            if($existing){
                Database::run("UPDATE education_enrollments SET status='active',enrolled_at=NOW() WHERE id=?",[(int)$existing['id']]);
                $id=(int)$existing['id'];
            }else{
                $id=Database::insert(
                    "INSERT INTO education_enrollments(tenant_id,product_id,class_id,student_id,status)
                     VALUES(?,?,?,?,'active')",
                    [$context->tenantId,$context->productId,$classId,$studentId]
                );
            }
            (new WorkflowReportingService())->recordTransition(
                $context,'education_enrollment',$id,'status.changed',
                $existing?(string)$existing['status']:'not_enrolled','active','',
                ['class_id'=>$classId]
            );
            $pdo->commit();
            return $id;
        }catch(\Throwable $error){
            if($pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
    }

    public function markAttendance(TenantContext $context,int $classId,int $studentId,string $date,string $status,string $note=''): void
    {
        $this->authorize($context,'education.attendance.manage');
        if(!in_array($status,['present','absent','late','excused'],true))throw new \InvalidArgumentException('Invalid attendance status.');
        $day=\DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        $errors=\DateTimeImmutable::getLastErrors();
        if(!$day||($errors!==false&&($errors['warning_count']>0||$errors['error_count']>0))||$day->format('Y-m-d')!==$date)throw new \InvalidArgumentException('Attendance date must use YYYY-MM-DD.');
        $class=Database::one(
            'SELECT id,DATE(starts_at) AS start_date,DATE(ends_at) AS end_date
             FROM education_classes WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',
            [$classId,$context->tenantId,$context->productId,$context->branchId]
        );
        if(!$class||$date<$class['start_date']||$date>$class['end_date'])throw new \DomainException('Attendance date is outside the class period.');
        if(!Database::scalar(
            "SELECT id FROM education_enrollments WHERE class_id=? AND student_id=? AND tenant_id=? AND product_id=? AND status='active'",
            [$classId,$studentId,$context->tenantId,$context->productId]
        ))throw new \DomainException('Student is not actively enrolled in this class.');
        Database::run(
            'INSERT INTO education_attendance(tenant_id,product_id,class_id,student_id,session_date,status,note,recorded_by)
             VALUES(?,?,?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE status=VALUES(status),note=VALUES(note),recorded_by=VALUES(recorded_by),updated_at=NOW()',
            [$context->tenantId,$context->productId,$classId,$studentId,$date,$status,mb_substr(trim($note),0,255),$context->userId]
        );
    }

    public function attendance(TenantContext $context,int $classId,string $date): array
    {
        $this->authorize($context,'education.attendance.view');
        if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date))throw new \InvalidArgumentException('Attendance date must use YYYY-MM-DD.');
        if(!Database::scalar(
            'SELECT id FROM education_classes WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',
            [$classId,$context->tenantId,$context->productId,$context->branchId]
        ))throw new \DomainException('Class not found in selected scope.');
        return Database::all(
            'SELECT s.id AS student_id,s.student_code,s.full_name,s.phone,a.status,a.note,a.session_date
             FROM education_enrollments e JOIN education_students s ON s.id=e.student_id
             LEFT JOIN education_attendance a ON a.class_id=e.class_id AND a.student_id=e.student_id AND a.session_date=?
             WHERE e.class_id=? AND e.tenant_id=? AND e.product_id=? AND e.status=\'active\'
             ORDER BY s.full_name,s.id',
            [$date,$classId,$context->tenantId,$context->productId]
        );
    }

    public function linkClassBooking(TenantContext $context,int $classId,array $input): array
    {
        $this->authorize($context,'education.classes.manage');
        $classroomId=(int)($input['classroom_resource_id']??0);
        $instructorId=(int)($input['instructor_resource_id']??0);
        if($classroomId<1||$instructorId<1)throw new \InvalidArgumentException('A real classroom Resource and instructor Staff Resource are required.');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $class=Database::one('SELECT id,title,instructor_name,starts_at,ends_at,capacity,status,booking_id,classroom_resource_id,instructor_resource_id FROM education_classes WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$classId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$class)throw new \DomainException('Class not found in the current branch.');
            if(!in_array($class['status'],['planned','open'],true))throw new \DomainException('Class resources must be linked before the class starts.');
            if((int)($class['booking_id']??0)>0){
                if((int)$class['classroom_resource_id']!==$classroomId||(int)$class['instructor_resource_id']!==$instructorId)throw new \DomainException('Class is already linked to different resources.');
                $pdo->commit();
                return ['booking_id'=>(int)$class['booking_id'],'classroom_resource_id'=>$classroomId,'instructor_resource_id'=>$instructorId,'idempotent_replay'=>true];
            }
            $classroom=Database::one("SELECT id,resource_type,capacity_units,status FROM resources WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) FOR UPDATE",[$classroomId,$context->tenantId,$context->productId,$context->branchId]);
            $instructor=Database::one("SELECT id,resource_type,name,status FROM resources WHERE id=? AND tenant_id=? AND product_id=? AND branch_id IN (0,?) FOR UPDATE",[$instructorId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$classroom||$classroom['resource_type']!=='classroom'||$classroom['status']!=='active'||(int)$classroom['capacity_units']<(int)$class['capacity'])throw new \DomainException('Classroom Resource must be active and have enough capacity for the class.');
            if(!$instructor||$instructor['resource_type']!=='staff'||$instructor['status']!=='active'||(trim((string)$class['instructor_name'])!==''&&mb_strtolower(trim((string)$instructor['name']))!==mb_strtolower(trim((string)$class['instructor_name']))))throw new \DomainException('Instructor must resolve to the matching active Staff Resource.');
            $staffProfile=Database::one("SELECT p.id FROM staff_profiles p JOIN resources r ON r.id=p.resource_id WHERE p.resource_id=? AND p.tenant_id=? AND p.product_id=? AND p.branch_id IN (0,?) AND p.status='active' AND r.status='active' AND r.resource_type='staff' AND r.availability_mode='scheduled'",[$instructorId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$staffProfile)throw new \DomainException('Instructor must use an active shared Staff profile with scheduled Resource availability.');
            $bookingId=(new ResourceBookingService())->createBooking($context,[
                'code'=>'EDU-CLASS-'.$classId,
                'title'=>mb_substr((string)$class['title'],0,180),
                'starts_at'=>(string)$class['starts_at'],
                'ends_at'=>(string)$class['ends_at'],
                'idempotency_key'=>'education-class:'.$context->productId.':'.$classId,
                'resources'=>[['resource_id'=>$classroomId,'capacity_units'=>1],['resource_id'=>$instructorId,'capacity_units'=>1]],
            ]);
            Database::run('UPDATE education_classes SET classroom_resource_id=?,instructor_resource_id=?,booking_id=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$classroomId,$instructorId,$bookingId,$classId,$context->tenantId,$context->productId,$context->branchId]);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'education.class.resources.linked','education_class',$classId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'booking_id'=>$bookingId,'classroom_resource_id'=>$classroomId,'instructor_resource_id'=>$instructorId],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
            return ['booking_id'=>$bookingId,'classroom_resource_id'=>$classroomId,'instructor_resource_id'=>$instructorId,'idempotent_replay'=>false];
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function transitionClass(TenantContext $context,int $classId,string $nextStatus,string $reason=''): void
    {
        $this->authorize($context,'education.classes.manage');
        $allowed=['planned'=>['open','canceled'],'open'=>['in_progress','canceled'],'in_progress'=>['completed','canceled'],'completed'=>[],'canceled'=>[]];
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $class=Database::one('SELECT id,status,booking_id FROM education_classes WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$classId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$class)throw new \DomainException('Class not found in the current branch.');
            $current=(string)$class['status'];
            if($current===$nextStatus){$pdo->commit();return;}
            if(!in_array($nextStatus,$allowed[$current]??[],true))throw new \DomainException('Invalid class lifecycle transition.');
            $bookingId=(int)($class['booking_id']??0);
            if(in_array($nextStatus,['open','in_progress'],true)&&$bookingId<1)throw new \DomainException('Link a classroom and instructor Resource before opening or starting the class.');
            if($bookingId>0&&in_array($nextStatus,['completed','canceled'],true)){
                (new ResourceBookingService())->transitionBooking($context,$bookingId,$nextStatus==='completed'?'completed':'canceled','Education class '.$nextStatus.': '.$reason);
            }
            Database::run('UPDATE education_classes SET status=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$nextStatus,$classId,$context->tenantId,$context->productId,$context->branchId]);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'education.class.transition','education_class',$classId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'from'=>$current,'to'=>$nextStatus,'reason'=>mb_substr(trim($reason),0,255)],JSON_THROW_ON_ERROR)]);
            (new WorkflowReportingService())->recordTransition($context,'education_class',$classId,'status.changed',$current,$nextStatus,$reason);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function transferEnrollment(TenantContext $context,int $enrollmentId,int $targetClassId): int
    {
        $this->authorize($context,'education.classes.manage');
        if($enrollmentId<1||$targetClassId<1)throw new \InvalidArgumentException('Valid enrollment and target class identifiers are required.');
        $pdo=Database::pdo();$pdo->beginTransaction();
        try{
            $enrollment=Database::one("SELECT id,class_id,student_id,status FROM education_enrollments WHERE id=? AND tenant_id=? AND product_id=? FOR UPDATE",[$enrollmentId,$context->tenantId,$context->productId]);
            if(!$enrollment||$enrollment['status']!=='active')throw new \DomainException('Active enrollment not found in the current product.');
            $classIds=array_values(array_unique([(int)$enrollment['class_id'],$targetClassId]));sort($classIds,SORT_NUMERIC);
            $locked=[];
            foreach($classIds as $id){
                $row=Database::one('SELECT id,capacity,status,booking_id FROM education_classes WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$id,$context->tenantId,$context->productId,$context->branchId]);
                if(!$row)throw new \DomainException('Source or target class is outside the current branch.');
                $locked[$id]=$row;
            }
            if((int)$enrollment['class_id']===$targetClassId){$pdo->commit();return $enrollmentId;}
            $target=$locked[$targetClassId];
            if($target['status']!=='open'||(int)($target['booking_id']??0)<1)throw new \DomainException('Target class must be open and linked to classroom/instructor Resources.');
            $duplicate=Database::one('SELECT id,status FROM education_enrollments WHERE class_id=? AND student_id=? FOR UPDATE',[$targetClassId,(int)$enrollment['student_id']]);
            if($duplicate)throw new \DomainException('Student already has an enrollment record in the target class.');
            $count=(int)Database::scalar("SELECT COUNT(*) FROM education_enrollments WHERE class_id=? AND status='active'",[$targetClassId]);
            if($count>=(int)$target['capacity'])throw new \DomainException('Target class capacity has been reached.');
            Database::run("UPDATE education_enrollments SET status='canceled' WHERE id=? AND tenant_id=? AND product_id=?",[$enrollmentId,$context->tenantId,$context->productId]);
            $newId=Database::insert("INSERT INTO education_enrollments(tenant_id,product_id,class_id,student_id,status) VALUES(?,?,?,?,'active')",[$context->tenantId,$context->productId,$targetClassId,(int)$enrollment['student_id']]);
            (new WorkflowReportingService())->recordTransition($context,'education_enrollment',$newId,'class.transferred',(string)$enrollment['class_id'],(string)$targetClassId,'',['source_enrollment_id'=>$enrollmentId]);
            $pdo->commit();return $newId;
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    private function authorize(TenantContext $context,string $permission): void
    {
        (new ModuleAccessService())->requirePermission($context,'education-operations',$permission);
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
