<?php
declare(strict_types=1);
namespace App\Dashboard;
use App\Core\Database;
use App\Core\TenantContext;
use App\Services\IndustryVerticalService;
use App\Services\EducationService;
use App\Services\ResourceBookingService;
use App\Services\CustomerCRMService;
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
  if($context!==null&&$context->productId>0){
   self::registerEducationWorkflowForms($definitions,$actions,$context);
   self::registerIndustryWorkflowForms($definitions,$actions,$context);
  }
  return ['definitions'=>$definitions,'actions'=>$actions];
 }
 private static function registerEducationWorkflowForms(DashboardFormRegistry $definitions,DashboardFormActionRegistry $actions,TenantContext $context):void{
  if((string)Database::scalar('SELECT slug FROM saas_products WHERE id=? LIMIT 1',[$context->productId])!=='education-management')return;
  $edu=new EducationService();$courses=[];$classes=[];$students=[];$resources=[];$enrollments=[];$customers=[];
  try{$courses=$edu->courses($context);}catch(\DomainException){}
  try{$classes=$edu->classes($context);}catch(\DomainException){}
  try{$students=$edu->students($context);}catch(\DomainException){}
  try{$resources=(new ResourceBookingService())->resources($context);}catch(\DomainException){}
  try{$customers=(new CustomerCRMService())->list($context,100);}catch(\DomainException){}
  try{$enrollments=Database::all("SELECT e.id,cl.title AS class_title,s.full_name FROM education_enrollments e JOIN education_classes cl ON cl.id=e.class_id AND cl.tenant_id=e.tenant_id AND cl.product_id=e.product_id JOIN education_students s ON s.id=e.student_id AND s.tenant_id=e.tenant_id AND s.product_id=e.product_id WHERE e.tenant_id=? AND e.product_id=? AND cl.branch_id=? AND s.branch_id IN (0,?) AND e.status='active' ORDER BY e.id DESC LIMIT 100",[$context->tenantId,$context->productId,$context->branchId,$context->branchId]);}catch(\Throwable){}
  $opts=static function(array $rows,callable $label):array{$out=[];foreach(array_slice($rows,0,100) as $row){$id=(int)($row['id']??0);if($id>0)$out[]=['value'=>(string)$id,'label'=>$label($row)];}return $out;};
  $courseOptions=$opts(array_values(array_filter($courses,static fn(array $r):bool=>($r['status']??'')==='published')),static fn(array $r):string=>(string)($r['title']??$r['id']));
  $allCourseOptions=$opts($courses,static fn(array $r):string=>(string)($r['title']??$r['id']));
  $classOptions=$opts($classes,static fn(array $r):string=>(string)($r['title']??'کلاس').' (#'.(string)$r['id'].')');
  $transitionableClasses=$opts(array_values(array_filter($classes,static fn(array $r):bool=>in_array(($r['status']??''),['planned','open','in_progress'],true))),static fn(array $r):string=>(string)($r['title']??'کلاس').' (#'.(string)$r['id'].')');
  $openClasses=$opts(array_values(array_filter($classes,static fn(array $r):bool=>($r['status']??'')==='open'&&(int)($r['booking_id']??0)>0)),static fn(array $r):string=>(string)($r['title']??'کلاس').' (#'.(string)$r['id'].')');
  $linkableClasses=$opts(array_values(array_filter($classes,static fn(array $r):bool=>in_array(($r['status']??''),['planned','open'],true)&&(int)($r['booking_id']??0)<1)),static fn(array $r):string=>(string)($r['title']??'کلاس').' (#'.(string)$r['id'].')');
  $activeStudents=array_values(array_filter($students,static fn(array $r):bool=>($r['status']??'')==='active'));
  $linkedRows=Database::all("SELECT record_id FROM industry_record_links WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug='education-student' AND customer_profile_id IS NOT NULL",[$context->tenantId,$context->productId,$context->branchId]);
  $linkedIds=array_fill_keys(array_map('intval',array_column($linkedRows,'record_id')),true);
  $linkedStudents=array_values(array_filter($activeStudents,static fn(array $r):bool=>isset($linkedIds[(int)$r['id']])));
  $unlinkedStudents=array_values(array_filter($activeStudents,static fn(array $r):bool=>!isset($linkedIds[(int)$r['id']])));
  $studentOptions=$opts($linkedStudents,static fn(array $r):string=>(string)($r['full_name']??'هنرجو').' (#'.(string)$r['id'].')');
  $activeStudentOptions=$opts($activeStudents,static fn(array $r):string=>(string)($r['full_name']??'هنرجو').' (#'.(string)$r['id'].')');
  $unlinkedStudentOptions=$opts($unlinkedStudents,static fn(array $r):string=>(string)($r['full_name']??'هنرجو').' (#'.(string)$r['id'].')');
  $customerOptions=$opts($customers,static fn(array $r):string=>(string)($r['display_name']??'مشتری').' (#'.(string)$r['id'].')');
  $classrooms=$opts(array_values(array_filter($resources,static fn(array $r):bool=>($r['resource_type']??'')==='classroom'&&($r['status']??'')==='active'&&($r['availability_mode']??'')==='scheduled')),static fn(array $r):string=>(string)($r['name']??$r['code']??$r['id']));
  $staffResourceIds=[];
  try {
   $staffProfiles=Database::all("SELECT p.resource_id FROM staff_profiles p JOIN resources r ON r.id=p.resource_id WHERE p.tenant_id=? AND p.product_id=? AND p.branch_id IN (0,?) AND p.status='active' AND r.status='active' AND r.resource_type='staff' AND r.availability_mode='scheduled'",[$context->tenantId,$context->productId,$context->branchId]);
   $staffResourceIds=array_fill_keys(array_map('intval',array_column($staffProfiles,'resource_id')),true);
  } catch(\\Throwable) {}
  $staff=$opts(array_values(array_filter($resources,static fn(array $r):bool=>($r['resource_type']??'')==='staff'&&($r['status']??'')==='active'&&($r['availability_mode']??'')==='scheduled'&&isset($staffResourceIds[(int)$r['id']]))),static fn(array $r):string=>(string)($r['name']??$r['code']??$r['id']));
  $register=static function(string $id,string $title,string $permission,array $fields,string $operation)use($definitions,$actions):void{
   $definitions->register(DashboardFormDefinition::fromArray(['id'=>$id,'product'=>'education-management','title'=>$title,'permission'=>$permission,'entitlement'=>'education.operations.enabled','fields'=>$fields,'supports_drafts'=>false]));
   $actions->register('education-management',$id,new EducationWorkflowFormHandler($operation));
  };
  $register('course-create','ایجاد دوره آموزشی','education.courses.manage',[
   ['name'=>'code','type'=>'text','label'=>'کد دوره','required'=>true,'min_length'=>2,'max_length'=>60],
   ['name'=>'title','type'=>'text','label'=>'عنوان دوره','required'=>true,'max_length'=>160],
   ['name'=>'description','type'=>'textarea','label'=>'توضیحات','required'=>false,'max_length'=>1000],
   ['name'=>'duration_weeks','type'=>'number','label'=>'مدت (هفته)','required'=>true,'min'=>1,'max'=>520],
   ['name'=>'price','type'=>'number','label'=>'شهریه','required'=>true,'min'=>0]
  ],'course.create');
  if($allCourseOptions!==[])$register('course-status','تغییر وضعیت دوره','education.courses.manage',[
   ['name'=>'course_id','type'=>'select','label'=>'دوره','required'=>true,'options'=>$allCourseOptions],
   ['name'=>'status','type'=>'select','label'=>'وضعیت','required'=>true,'options'=>[['value'=>'draft','label'=>'پیش‌نویس'],['value'=>'published','label'=>'منتشرشده'],['value'=>'archived','label'=>'بایگانی']]]
  ],'course.status');
  if($courseOptions!==[])$register('class-create','ایجاد کلاس','education.classes.manage',[
   ['name'=>'course_id','type'=>'select','label'=>'دوره منتشرشده','required'=>true,'options'=>$courseOptions],
   ['name'=>'title','type'=>'text','label'=>'عنوان کلاس','required'=>true,'max_length'=>160],
   ['name'=>'instructor_name','type'=>'text','label'=>'نام مدرس','required'=>false,'max_length'=>120],
   ['name'=>'starts_at','type'=>'text','label'=>'شروع (YYYY-MM-DD HH:MM:SS)','required'=>true,'max_length'=>19],
   ['name'=>'ends_at','type'=>'text','label'=>'پایان (YYYY-MM-DD HH:MM:SS)','required'=>true,'max_length'=>19],
   ['name'=>'capacity','type'=>'number','label'=>'ظرفیت','required'=>true,'min'=>1,'max'=>500]
  ],'class.create');
  if($transitionableClasses!==[])$register('class-transition','تغییر وضعیت کلاس','education.classes.manage',[
   ['name'=>'class_id','type'=>'select','label'=>'کلاس','required'=>true,'options'=>$transitionableClasses],
   ['name'=>'status','type'=>'select','label'=>'وضعیت بعدی','required'=>true,'options'=>[['value'=>'open','label'=>'ثبت‌نام باز'],['value'=>'in_progress','label'=>'در حال برگزاری'],['value'=>'completed','label'=>'تکمیل‌شده'],['value'=>'canceled','label'=>'لغوشده']]],
   ['name'=>'reason','type'=>'text','label'=>'دلیل','required'=>false,'max_length'=>255]
  ],'class.transition');
  if($linkableClasses!==[]&&$classrooms!==[]&&$staff!==[])$register('class-resource-link','اتصال کلاس به منابع','education.classes.manage',[
   ['name'=>'class_id','type'=>'select','label'=>'کلاس','required'=>true,'options'=>$linkableClasses],
   ['name'=>'classroom_resource_id','type'=>'select','label'=>'کلاس‌درس','required'=>true,'options'=>$classrooms],
   ['name'=>'instructor_resource_id','type'=>'select','label'=>'منبع مدرس','required'=>true,'options'=>$staff]
  ],'class.link-booking');
  if($unlinkedStudentOptions!==[]&&$customerOptions!==[])$register('student-link-customer','اتصال هنرجو به پرونده مشتری','customers.manage',[
   ['name'=>'student_id','type'=>'select','label'=>'هنرجوی بدون پرونده مشتری','required'=>true,'options'=>$unlinkedStudentOptions],
   ['name'=>'customer_id','type'=>'select','label'=>'پرونده مشتری','required'=>true,'options'=>$customerOptions]
  ],'student.link-customer');
  if($openClasses!==[]&&$studentOptions!==[])$register('class-enroll','ثبت‌نام هنرجو در کلاس','education.classes.manage',[
   ['name'=>'class_id','type'=>'select','label'=>'کلاس باز','required'=>true,'options'=>$openClasses],
   ['name'=>'student_id','type'=>'select','label'=>'هنرجوی فعال','required'=>true,'options'=>$studentOptions]
  ],'class.enroll');
  if($classOptions!==[]&&$activeStudentOptions!==[])$register('attendance-mark','ثبت حضور و غیاب','education.attendance.manage',[
   ['name'=>'class_id','type'=>'select','label'=>'کلاس','required'=>true,'options'=>$classOptions],
   ['name'=>'student_id','type'=>'select','label'=>'هنرجو','required'=>true,'options'=>$activeStudentOptions],
   ['name'=>'date','type'=>'date','label'=>'تاریخ جلسه','required'=>true],
   ['name'=>'status','type'=>'select','label'=>'وضعیت حضور','required'=>true,'options'=>[['value'=>'present','label'=>'حاضر'],['value'=>'absent','label'=>'غایب'],['value'=>'late','label'=>'با تأخیر'],['value'=>'excused','label'=>'موجه']]],
   ['name'=>'note','type'=>'textarea','label'=>'یادداشت','required'=>false,'max_length'=>255]
  ],'attendance.mark');
  if($enrollments!==[]&&$openClasses!==[])$register('enrollment-transfer','انتقال ثبت‌نام','education.classes.manage',[
   ['name'=>'enrollment_id','type'=>'select','label'=>'ثبت‌نام فعال','required'=>true,'options'=>$opts($enrollments,static fn(array $r):string=>(string)$r['full_name'].' — '.(string)$r['class_title'].' (#'.(string)$r['id'].')')],
   ['name'=>'target_class_id','type'=>'select','label'=>'کلاس مقصد','required'=>true,'options'=>$openClasses]
  ],'enrollment.transfer');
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
  if($type==='number')$result['min']=0;elseif($type==='text')$result['max_length']=500;
  return $result;
 }
}
