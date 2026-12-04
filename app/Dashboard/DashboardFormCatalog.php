<?php
declare(strict_types=1);
namespace App\Dashboard;
use App\Core\Database;
use App\Core\TenantContext;
use App\Services\IndustryVerticalService;
/** Server-owned form catalog. Client manifests never supply handlers or schemas. */
final class DashboardFormCatalog
{
 public static function build(?TenantContext $context=null):array{
  $definitions=new DashboardFormRegistry();$actions=new DashboardFormActionRegistry();
  $student=DashboardFormDefinition::fromArray([
   'id'=>'student-create','product'=>'education-management','title'=>'ثبت هنرجوی جدید',
   'permission'=>'education.students.manage','entitlement'=>'education.operations.enabled',
   'fields'=>[
    ['name'=>'full_name','type'=>'text','label'=>'نام کامل','required'=>true,'max_length'=>160],
    ['name'=>'student_code','type'=>'text','label'=>'کد هنرجو','required'=>false,'max_length'=>60],
    ['name'=>'phone','type'=>'tel','label'=>'شماره تماس','required'=>false,'max_length'=>20],
    ['name'=>'email','type'=>'email','label'=>'ایمیل','required'=>false,'max_length'=>190],
   ],'supports_drafts'=>false
  ]);
  $definitions->register($student);$actions->register('education-management','student-create',new EducationStudentCreateFormHandler());
  if($context!==null&&$context->branchId>0&&$context->productId>0)self::registerIndustryWorkflowForms($definitions,$actions,$context);
  return ['definitions'=>$definitions,'actions'=>$actions];
 }
 private static function registerIndustryWorkflowForms(DashboardFormRegistry $definitions,DashboardFormActionRegistry $actions,TenantContext $context):void{
  try{$workflow=(new IndustryVerticalService())->dashboardDefinition($context);}
  catch(\DomainException){return;}
  if(!is_array($workflow)||empty($workflow['can_manage']))return;
  $product=(string)Database::scalar('SELECT slug FROM saas_products WHERE id=? LIMIT 1',[$context->productId]);
  $industry=(string)($workflow['industry']??'');if($product===''||$industry==='')return;
  $permission='industry.'.$industry.'.manage';
  if(!empty($workflow['create_allowed'])){
   $fields=[['name'=>'code','type'=>'text','label'=>'کد یکتا','required'=>true,'min_length'=>2,'max_length'=>60]];
   foreach(($workflow['fields']??[]) as $name=>$field)$fields[]=self::formField((string)$name,$field,true);
   $definitions->register(DashboardFormDefinition::fromArray(['id'=>'industry-record-create','version'=>1,'product'=>$product,'title'=>'ثبت رکورد عملیاتی','permission'=>$permission,'fields'=>$fields,'supports_drafts'=>false]));
   $actions->register($product,'industry-record-create',new IndustryWorkflowFormHandler('create'));
  }
  if(!empty($workflow['update_allowed'])&&is_array($workflow['editable_fields']??null)){
   $fields=[];foreach($workflow['editable_fields'] as $name)if(isset($workflow['fields'][$name]))$fields[]=self::formField((string)$name,$workflow['fields'][$name],false);
   if($fields!==[]){
    $definitions->register(DashboardFormDefinition::fromArray(['id'=>'industry-record-update','version'=>1,'product'=>$product,'title'=>'ویرایش رکورد عملیاتی','permission'=>$permission,'fields'=>$fields,'supports_drafts'=>false]));
    $actions->register($product,'industry-record-update',new IndustryWorkflowFormHandler('update'));
   }
  }
 }
 private static function formField(string $name,array $field,bool $required):array{
  $type=match((string)($field['type']??'string')){'int','decimal'=>'number','date'=>'date',default=>'text'};
  $result=['name'=>$name,'type'=>$type,'label'=>(string)($field['label']??$name),'required'=>$required&&!empty($field['required'])];
  if($type==='number'){$result['min']=0;$result['step']=(($field['type']??'')==='decimal')?'0.001':'1';}elseif($type==='text')$result['max_length']=500;
  return $result;
 }
}
