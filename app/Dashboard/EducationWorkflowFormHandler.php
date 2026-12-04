<?php
declare(strict_types=1);
namespace App\Dashboard;
use App\Core\TenantContext;
use App\Services\EducationService;
/** Shared Forms Engine adapter for Education specialist workflows. */
final class EducationWorkflowFormHandler implements DashboardFormActionHandlerInterface
{
 public function __construct(private readonly string $operation){}
 public function create(TenantContext $context,array $values):array{
  $service=new EducationService();
  return match($this->operation){
   'course.create'=>['id'=>$service->createCourse($context,$values),'created'=>true],
   'course.status'=>$this->courseStatus($service,$context,$values),
   'class.create'=>['id'=>$service->createClass($context,$values),'created'=>true],
   'class.transition'=>$this->classTransition($service,$context,$values),
   'class.link-booking'=>$service->linkClassBooking($context,(int)$values['class_id'],['classroom_resource_id'=>(int)$values['classroom_resource_id'],'instructor_resource_id'=>(int)$values['instructor_resource_id']]),
   'class.enroll'=>['id'=>$service->enroll($context,(int)$values['class_id'],(int)$values['student_id']),'enrolled'=>true],
   'student.link-customer'=>$this->linkStudentCustomer($service,$context,$values),
   'attendance.mark'=>$this->attendance($service,$context,$values),
   'enrollment.transfer'=>['id'=>$service->transferEnrollment($context,(int)$values['enrollment_id'],(int)$values['target_class_id']),'transferred'=>true],
   default=>throw new \DomainException('Unsupported Education workflow form operation.'),
  };
 }
 private function courseStatus(EducationService $service,TenantContext $context,array $values):array{
  $service->setCourseStatus($context,(int)$values['course_id'],(string)$values['status']);
  return ['course_id'=>(int)$values['course_id'],'status'=>(string)$values['status'],'updated'=>true];
 }
 private function classTransition(EducationService $service,TenantContext $context,array $values):array{
  $service->transitionClass($context,(int)$values['class_id'],(string)$values['status'],(string)($values['reason']??''));
  return ['class_id'=>(int)$values['class_id'],'status'=>(string)$values['status'],'updated'=>true];
 }
 private function attendance(EducationService $service,TenantContext $context,array $values):array{
  $service->markAttendance($context,(int)$values['class_id'],(int)$values['student_id'],(string)$values['date'],(string)$values['status'],(string)($values['note']??''));
  return ['class_id'=>(int)$values['class_id'],'student_id'=>(int)$values['student_id'],'marked'=>true];
 }
 private function linkStudentCustomer(EducationService $service,TenantContext $context,array $values):array{
  $service->linkStudentCustomer($context,(int)$values['student_id'],(int)$values['customer_id']);
  return ['student_id'=>(int)$values['student_id'],'customer_id'=>(int)$values['customer_id'],'linked'=>true];
 }
 public function update(TenantContext $context,int $recordId,array $values):array{throw new \DomainException('Education workflow forms do not support generic updates.');}
 public function delete(TenantContext $context,int $recordId):void{throw new \DomainException('Education workflow forms do not support deletion.');}
}
