<?php
declare(strict_types=1);
namespace App\Dashboard;
/** First real action adapters; other product actions are registered only with domain-service backing. */
final class DashboardActionCatalog
{
 public static function build():DashboardActionRegistry{
  $r=new DashboardActionRegistry();
  $base=['product'=>'education-management','category'=>'students','permission'=>'education.students.manage','entitlement'=>'education.operations.enabled','input_schema'=>[
   ['name'=>'full_name','type'=>'string','required'=>true,'max_length'=>160],['name'=>'student_code','type'=>'string','max_length'=>60],['name'=>'phone','type'=>'string','max_length'=>20],['name'=>'email','type'=>'string','max_length'=>190]
  ],'output_schema'=>[['name'=>'student_id','type'=>'integer','required'=>true,'min'=>1]],'idempotent'=>true,'retryable'=>false,'rate_limit'=>['max'=>10,'window'=>60]];
  $r->register(DashboardActionDefinition::fromArray($base+['id'=>'student.create','title'=>'ایجاد هنرجو','description'=>'ثبت هنرجو از طریق سرویس دامنه آموزش']),new EducationStudentActionHandler('create'));
  $r->register(DashboardActionDefinition::fromArray(['product'=>'education-management','id'=>'student.update','title'=>'ویرایش هنرجو','category'=>'students','permission'=>'education.students.manage','entitlement'=>'education.operations.enabled','input_schema'=>[
   ['name'=>'student_id','type'=>'integer','required'=>true,'min'=>1],['name'=>'full_name','type'=>'string','required'=>true,'max_length'=>160],['name'=>'student_code','type'=>'string','max_length'=>60],['name'=>'phone','type'=>'string','max_length'=>20],['name'=>'email','type'=>'string','max_length'=>190]
  ],'output_schema'=>[['name'=>'student_id','type'=>'integer','required'=>true,'min'=>1],['name'=>'updated','type'=>'boolean','required'=>true]],'idempotent'=>true,'rate_limit'=>['max'=>10,'window'=>60]]),new EducationStudentActionHandler('update'));
  $r->register(DashboardActionDefinition::fromArray(['product'=>'education-management','id'=>'student.archive','title'=>'بایگانی هنرجو','category'=>'students','permission'=>'education.students.manage','entitlement'=>'education.operations.enabled','input_schema'=>[['name'=>'student_id','type'=>'integer','required'=>true,'min'=>1]],'output_schema'=>[['name'=>'student_id','type'=>'integer','required'=>true,'min'=>1],['name'=>'archived','type'=>'boolean','required'=>true]],'sensitivity'=>'destructive','confirmation'=>true,'idempotent'=>true,'rate_limit'=>['max'=>5,'window'=>60]]),new EducationStudentActionHandler('archive'));
  return $r;
 }
}