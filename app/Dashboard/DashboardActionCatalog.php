<?php
declare(strict_types=1);
namespace App\Dashboard;
use App\Core\TenantContext;
use App\Services\IndustryVerticalService;
/** Server-owned action definitions and explicit domain handlers. */
final class DashboardActionCatalog
{
 public static function build(?TenantContext $context=null):DashboardActionRegistry{
  $r=new DashboardActionRegistry();
  $base=['product'=>'education-management','category'=>'students','permission'=>'education.students.manage','entitlement'=>'education.operations.enabled',
   'input_schema'=>[
    ['name'=>'full_name','type'=>'string','required'=>true,'max_length'=>160],['name'=>'student_code','type'=>'string','max_length'=>60],
    ['name'=>'phone','type'=>'string','max_length'=>20],['name'=>'email','type'=>'string','max_length'=>190]],
   'output_schema'=>[['name'=>'student_id','type'=>'integer','required'=>true,'min'=>1]],'idempotent'=>true,'retryable'=>false,'rate_limit'=>['max'=>10,'window'=>60]];
  $r->register(DashboardActionDefinition::fromArray($base+['id'=>'student.create','title'=>'ایجاد هنرجو','description'=>'ثبت هنرجو از طریق سرویس دامنه آموزش']),new EducationStudentActionHandler('create'));
  $r->register(DashboardActionDefinition::fromArray(['product'=>'education-management','id'=>'student.update','title'=>'ویرایش هنرجو','category'=>'students','permission'=>'education.students.manage','entitlement'=>'education.operations.enabled',
   'input_schema'=>[['name'=>'student_id','type'=>'integer','required'=>true,'min'=>1],['name'=>'full_name','type'=>'string','required'=>true,'max_length'=>160],['name'=>'student_code','type'=>'string','max_length'=>60],['name'=>'phone','type'=>'string','max_length'=>20],['name'=>'email','type'=>'string','max_length'=>190]],
   'output_schema'=>[['name'=>'student_id','type'=>'integer','required'=>true,'min'=>1],['name'=>'updated','type'=>'boolean','required'=>true]],'idempotent'=>true,'rate_limit'=>['max'=>10,'window'=>60]]),new EducationStudentActionHandler('update'));
  $r->register(DashboardActionDefinition::fromArray(['product'=>'education-management','id'=>'student.archive','title'=>'بایگانی هنرجو','category'=>'students','permission'=>'education.students.manage','entitlement'=>'education.operations.enabled',
   'input_schema'=>[['name'=>'student_id','type'=>'integer','required'=>true,'min'=>1]],'output_schema'=>[['name'=>'student_id','type'=>'integer','required'=>true,'min'=>1],['name'=>'archived','type'=>'boolean','required'=>true]],
   'sensitivity'=>'destructive','confirmation'=>true,'idempotent'=>true,'rate_limit'=>['max'=>5,'window'=>60]]),new EducationStudentActionHandler('archive'));
  if($context!==null&&$context->branchId>0&&$context->productId>0)self::registerIndustryWorkflowActions($r,$context);
  return $r;
 }
 private static function registerIndustryWorkflowActions(DashboardActionRegistry $registry,TenantContext $context):void{
  $workflow=(new IndustryVerticalService())->dashboardDefinition($context);
  if(!is_array($workflow)||empty($workflow['can_manage']))return;
  $industry=(string)($workflow['industry']??'');$product=(string)\App\Core\Database::scalar('SELECT slug FROM saas_products WHERE id=? LIMIT 1',[$context->productId]);
  $statuses=array_values(array_filter($workflow['statuses']??[],'is_string'));
  if($industry===''||$industry==='travel-agency'||$product===''||$statuses===[])return;
  $registry->register(DashboardActionDefinition::fromArray([
   'id'=>'industry.workflow.transition','version'=>1,'product'=>$product,'title'=>'تغییر وضعیت رکورد','description'=>'اجرای انتقال وضعیت با State Machine سمت سرور',
   'category'=>'workflow','permission'=>'industry.'.$industry.'.manage','entitlement'=>$industry.'.operations.enabled',
   'input_schema'=>[['name'=>'record_id','type'=>'integer','required'=>true,'min'=>1],['name'=>'status','type'=>'enum','required'=>true,'enum'=>$statuses]],
   'output_schema'=>[['name'=>'record_id','type'=>'integer','required'=>true,'min'=>1],['name'=>'status','type'=>'string','required'=>true,'max_length'=>40],['name'=>'updated','type'=>'boolean','required'=>true]],
   'idempotent'=>true,'retryable'=>false,'rate_limit'=>['max'=>30,'window'=>60]
  ]),new IndustryWorkflowActionHandler());
 }
}
