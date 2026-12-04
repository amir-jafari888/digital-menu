<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/app/bootstrap.php';
use App\Dashboard\DashboardActionDefinition;
use App\Dashboard\DashboardActionRegistry;
use App\Dashboard\DashboardActionHandlerInterface;
use App\Dashboard\DashboardActionContext;
use App\Dashboard\DashboardActionValidator;
$assert=static function(bool $v,string $m):void{if(!$v)throw new RuntimeException($m);};
$throws=static function(callable $f):void{try{$f();}catch(InvalidArgumentException){return;}throw new RuntimeException('Expected InvalidArgumentException.');};
$d=DashboardActionDefinition::fromArray(['id'=>'demo.run','product'=>'education-management','title'=>'Demo','permission'=>'education.students.manage','input_schema'=>[
 ['name'=>'count','type'=>'integer','required'=>true,'min'=>1,'max'=>5],
 ['name'=>'mode','type'=>'enum','enum'=>['safe','strict']],
 ['name'=>'label','type'=>'string','max_length'=>12]
]]);
$v=new DashboardActionValidator();
$ok=$v->validate($d,['count'=>'3','mode'=>'safe','label'=>'test']);
$assert($ok['valid']&&$ok['values']['count']===3,'Input normalization failed.');
$bad=$v->validate($d,['count'=>9,'mode'=>'unsafe']);
$assert(!$bad['valid']&&isset($bad['errors']['count'],$bad['errors']['mode']),'Range and enum constraints must be enforced.');
$throws(static fn()=>$v->validate($d,['count'=>1,'untrusted'=>'x']));
$throws(static fn()=>DashboardActionDefinition::fromArray(['id'=>'bad','product'=>'education-management','title'=>'Bad','permission'=>'x','input_schema'=>[],'handler'=>'evil']));
$throws(static fn()=>DashboardActionDefinition::fromArray(['id'=>'bad','product'=>'education-management','title'=>'Bad','permission'=>'x','input_schema'=>[['name'=>'x','type'=>'enum']]]));
$r=new DashboardActionRegistry();
$handler=new class implements DashboardActionHandlerInterface{public function execute(DashboardActionContext $c,array $i):array{return ['ok'=>true];}};
$r->register($d,$handler);
$assert($r->get('education-management','demo.run')['handler']===$handler,'Handler lookup failed.');
$assert(count($r->forProduct('education-management'))===1,'Product action catalog lookup failed.');
try{$r->register($d,$handler);throw new RuntimeException('Duplicate action must be rejected.');}catch(LogicException){}
try{$r->get('cafe-management','demo.run');throw new RuntimeException('Cross-product resolution must fail.');}catch(OutOfBoundsException){}
$out=DashboardActionDefinition::fromArray(['id'=>'output.demo','product'=>'education-management','title'=>'Output','permission'=>'education.students.manage','input_schema'=>[],'output_schema'=>[['name'=>'id','type'=>'integer','required'=>true]]]);
$assert((new DashboardActionValidator())->validateOutput($out,['id'=>5])['valid'],'Output contract must accept declared values.');
$assert(!(new DashboardActionValidator())->validateOutput($out,['other'=>5])['valid'],'Output contract must reject unknown values.');
echo "DashboardActionEngineTest: OK\n";
