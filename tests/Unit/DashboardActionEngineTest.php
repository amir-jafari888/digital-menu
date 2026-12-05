<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{
 $prefix='App\\';if(!str_starts_with($class,$prefix))return;
 $file=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';
 if(is_file($file))require $file;
});
$assert=static function(bool $v,string $m):void{if(!$v)throw new RuntimeException($m);};
$throws=static function(callable $f):void{try{$f();}catch(InvalidArgumentException){return;}throw new RuntimeException('Expected InvalidArgumentException.');};
$d=\App\Dashboard\DashboardActionDefinition::fromArray(['id'=>'demo.run','product'=>'education-management','title'=>'Demo','permission'=>'education.students.manage','input_schema'=>[
 ['name'=>'count','type'=>'integer','required'=>true,'min'=>1,'max'=>5],
 ['name'=>'mode','type'=>'enum','enum'=>['safe','strict']],
 ['name'=>'label','type'=>'string','max_length'=>12]
]]);
$v=new \App\Dashboard\DashboardActionValidator();
$ok=$v->validate($d,['count'=>'3','mode'=>'safe','label'=>'test']);
$assert($ok['valid']&&$ok['values']['count']===3,'Input normalization failed.');
$bad=$v->validate($d,['count'=>9,'mode'=>'unsafe']);
$assert(!$bad['valid']&&isset($bad['errors']['count'],$bad['errors']['mode']),'Range and enum constraints must be enforced.');
$throws(static fn()=>$v->validate($d,['count'=>1,'untrusted'=>'x']));
$throws(static fn()=>$v->validate($d,['label'=>str_repeat('x',70000)]));
$throws(static fn()=>\App\Dashboard\DashboardActionDefinition::fromArray(['id'=>'bad','product'=>'education-management','title'=>'Bad','permission'=>'x','input_schema'=>[],'handler'=>'evil']));
$throws(static fn()=>\App\Dashboard\DashboardActionDefinition::fromArray(['id'=>'bad','product'=>'education-management','title'=>'Bad','permission'=>'x','input_schema'=>[['name'=>'x','type'=>'enum']]]));
$throws(static fn()=>\App\Dashboard\DashboardActionDefinition::fromArray(['id'=>'bad','product'=>'education-management','title'=>'Bad','permission'=>'x','input_schema'=>[['name'=>'x','type'=>'string','required'=>'yes']]]));
$throws(static fn()=>\App\Dashboard\DashboardActionDefinition::fromArray(['id'=>'bad','product'=>'education-management','title'=>'Bad','permission'=>'x','input_schema'=>[],'sensitivity'=>'destructive','confirmation'=>false]));
$throws(static fn()=>\App\Dashboard\DashboardActionDefinition::fromArray(['id'=>'bad','product'=>'education-management','title'=>'Bad','permission'=>'x','input_schema'=>[],'sensitivity'=>'sensitive','confirmation'=>false]));
$r=new \App\Dashboard\DashboardActionRegistry();
$handler=new class implements \App\Dashboard\DashboardActionHandlerInterface{public function execute(\App\Dashboard\DashboardActionContext $c,array $i):array{return ['ok'=>true];}};
$r->register($d,$handler);
$assert($r->get('education-management','demo.run')['handler']===$handler,'Handler lookup failed.');
$assert(count($r->forProduct('education-management'))===1,'Product action catalog lookup failed.');
try{$r->register($d,$handler);throw new RuntimeException('Duplicate action must be rejected.');}catch(LogicException){}
try{$r->get('cafe-management','demo.run');throw new RuntimeException('Cross-product resolution must fail.');}catch(OutOfBoundsException){}
$out=\App\Dashboard\DashboardActionDefinition::fromArray(['id'=>'output.demo','product'=>'education-management','title'=>'Output','permission'=>'education.students.manage','input_schema'=>[],'output_schema'=>[['name'=>'id','type'=>'integer','required'=>true]]]);
$assert((new \App\Dashboard\DashboardActionValidator())->validateOutput($out,['id'=>5])['valid'],'Output contract must accept declared values.');
$unknownOutputRejected=false;try{(new \App\Dashboard\DashboardActionValidator())->validateOutput($out,['other'=>5]);}catch(InvalidArgumentException){$unknownOutputRejected=true;}
$assert($unknownOutputRejected,'Output contract must reject unknown values.');
$missingOutput=(new \App\Dashboard\DashboardActionValidator())->validateOutput($out,[]);
$assert(!$missingOutput['valid']&&isset($missingOutput['errors']['id']),'Output contract must enforce required fields.');

$shared=\App\Dashboard\DashboardActionDefinition::fromArray(['id'=>'shared.read','product'=>'shared','title'=>'Shared','permission'=>'education.students.manage','input_schema'=>[]]);
$sharedRegistry=new \App\Dashboard\DashboardActionRegistry();
$sharedRegistry->register($shared,$handler);
$assert($sharedRegistry->get('education-management','shared.read')['definition']===$shared,'Shared actions must resolve for a concrete product.');
$assert(count($sharedRegistry->forProduct('education-management'))===1,'Shared actions must appear in product catalogs.');
$throws(static fn()=>\App\Dashboard\DashboardActionDefinition::fromArray(['id'=>'unsafe.retry','product'=>'education-management','title'=>'Unsafe retry','permission'=>'x','input_schema'=>[],'idempotent'=>false,'retryable'=>true]));
$throws(static fn()=>\App\Dashboard\DashboardActionDefinition::fromArray(['id'=>'unsafe.non-idempotent','product'=>'education-management','title'=>'Non-idempotent','permission'=>'x','input_schema'=>[],'idempotent'=>false]));
$throws(static fn()=>\App\Dashboard\DashboardActionDefinition::fromArray(['id'=>'unsafe.retryable','product'=>'education-management','title'=>'Unsupported retry','permission'=>'x','input_schema'=>[],'idempotent'=>true,'retryable'=>true]));

$nested=\App\Dashboard\DashboardActionDefinition::fromArray(['id'=>'nested.demo','product'=>'education-management','title'=>'Nested','permission'=>'education.students.manage','input_schema'=>[
 ['name'=>'contacts','type'=>'array','max_items'=>2,'items'=>['type'=>'object','fields'=>[
  ['name'=>'label','type'=>'string','required'=>true,'max_length'=>30],
  ['name'=>'channels','type'=>'array','max_items'=>2,'items'=>['type'=>'enum','enum'=>['email','phone']]]
 ]]]
]]);
$nestedOk=(new \App\Dashboard\DashboardActionValidator())->validate($nested,['contacts'=>[['label'=>'primary','channels'=>['email','phone']]]]);
$assert($nestedOk['valid'],'Nested object and bounded array validation must accept valid input.');
$nestedBad=(new \App\Dashboard\DashboardActionValidator())->validate($nested,['contacts'=>[['label'=>'primary','unexpected'=>true]]]);
$assert(!$nestedBad['valid'],'Nested objects must reject unknown fields.');
$badArrayShape=(new \App\Dashboard\DashboardActionValidator())->validate($nested,['contacts'=>['primary'=>['label'=>'primary']]]);
$assert(!$badArrayShape['valid']&&isset($badArrayShape['errors']['contacts']),'Array fields must reject associative object payloads.');
$catalog=\App\Dashboard\DashboardActionCatalog::build();
$educationActions=$catalog->forProduct('education-management');
$assert(count($educationActions)===3,'Only the three server-backed Education actions should be published in the initial catalog.');
$actionById=[];foreach($educationActions as $definition)$actionById[$definition->id]=$definition;
$assert(isset($actionById['student.create'],$actionById['student.update'],$actionById['student.archive']),'The initial Education action catalog is incomplete.');
$assert($actionById['student.archive']->confirmation&&$actionById['student.archive']->sensitivity==='destructive','Student archive must remain confirmation-protected.');
foreach($educationActions as $definition)$assert(!$definition->retryable,'Synchronous actions must not advertise automatic retries.');
$throws(static fn()=>\App\Dashboard\DashboardActionDefinition::fromArray(['id'=>'bad.version','product'=>'education-management','title'=>'Bad version','permission'=>'x','input_schema'=>[],'version'=>0]));
$throws(static fn()=>\App\Dashboard\DashboardActionDefinition::fromArray(['id'=>'bad.rate','product'=>'education-management','title'=>'Bad rate','permission'=>'x','input_schema'=>[],'rate_limit'=>['max'=>0,'window'=>60]]));
echo "DashboardActionEngineTest: OK\n";
