<?php
declare(strict_types=1);
namespace App\Dashboard;
/** Immutable, versioned and data-only action contract. */
final class DashboardActionDefinition
{
 private const KEYS=['id','version','product','title','description','category','permission','entitlement','input_schema','output_schema','sensitivity','confirmation','idempotent','retryable','timeout_seconds','rate_limit','active'];
 private function __construct(public readonly string $id,public readonly int $version,public readonly string $product,public readonly string $title,public readonly string $description,public readonly string $category,public readonly string $permission,public readonly ?string $entitlement,public readonly array $inputSchema,public readonly array $outputSchema,public readonly string $sensitivity,public readonly bool $confirmation,public readonly bool $idempotent,public readonly bool $retryable,public readonly int $timeoutSeconds,public readonly int $rateMax,public readonly int $rateWindow,public readonly bool $active){}
 public static function fromArray(array $v):self{
  foreach(array_keys($v) as $k)if(!in_array($k,self::KEYS,true))throw new \InvalidArgumentException('Unknown action definition property.');
  foreach(['id','product','title','permission','input_schema'] as $k)if(!array_key_exists($k,$v))throw new \InvalidArgumentException('Missing action definition property.');
  $id=(string)$v['id'];$product=(string)$v['product'];$permission=(string)$v['permission'];
  foreach([$id,$product,$permission] as $x)if($x===''||strlen($x)>120||!preg_match('/^[a-z0-9][a-z0-9._-]*$/',$x))throw new \InvalidArgumentException('Invalid action identifier or scope.');
  $title=(string)$v['title'];$description=(string)($v['description']??'');$category=(string)($v['category']??'operations');
  if($title===''||mb_strlen($title)>160||mb_strlen($description)>1000||!preg_match('/^[a-z][a-z0-9._-]{0,79}$/',$category))throw new \InvalidArgumentException('Invalid action presentation metadata.');
  $version=$v['version']??1;$timeout=$v['timeout_seconds']??10;
  if(!is_int($version)||$version<1||$version>100||!is_int($timeout)||$timeout<1||$timeout>30)throw new \InvalidArgumentException('Invalid action version or timeout.');
  $input=self::schema($v['input_schema']);$output=self::schema($v['output_schema']??[]);
  $sensitivity=$v['sensitivity']??'normal';if(!in_array($sensitivity,['normal','sensitive','destructive'],true))throw new \InvalidArgumentException('Invalid action sensitivity.');
  $rate=$v['rate_limit']??['max'=>20,'window'=>60];if(!is_array($rate)||!is_int($rate['max']??null)||!is_int($rate['window']??null)||$rate['max']<1||$rate['max']>1000||$rate['window']<1||$rate['window']>86400)throw new \InvalidArgumentException('Invalid action rate limit.');
  $entitlement=$v['entitlement']??null;if($entitlement!==null&&(!is_string($entitlement)||$entitlement===''||strlen($entitlement)>120||!preg_match('/^[a-z0-9][a-z0-9._-]*$/',$entitlement)))throw new \InvalidArgumentException('Invalid action entitlement.');
  foreach(['confirmation','idempotent','retryable','active'] as $flag)if(isset($v[$flag])&&!is_bool($v[$flag]))throw new \InvalidArgumentException('Action flags must be booleans.');
  $confirmation=$v['confirmation']??($sensitivity!=='normal');if($sensitivity!=='normal'&&!$confirmation)throw new \InvalidArgumentException('Destructive actions must require confirmation.');
  $idempotent=$v['idempotent']??true;$retryable=$v['retryable']??false;if(!$idempotent)throw new \InvalidArgumentException('Every dashboard write action must be idempotent.');if($retryable&&!$idempotent)throw new \InvalidArgumentException('Retryable actions must be idempotent.');if($retryable)throw new \InvalidArgumentException('Automatic retries are not supported by the synchronous Actions Engine.');
  return new self($id,$version,$product,$title,$description,$category,$permission,$entitlement,$input,$output,$sensitivity,$confirmation,$idempotent,$retryable,$timeout,$rate['max'],$rate['window'],$v['active']??true);
 }
 private static function schema(mixed $schema,int $depth=0):array{
  if(!is_array($schema)||count($schema)>80||$depth>3)throw new \InvalidArgumentException('Invalid or excessively nested action schema.');
  $seen=[];$allowed=['name','type','required','max_length','min','max','enum','max_items','items','fields'];
  foreach($schema as $field){
   if(!is_array($field)||array_diff(array_keys($field),$allowed)||!isset($field['name'],$field['type']))throw new \InvalidArgumentException('Invalid action schema field.');
   $name=$field['name'];if(!is_string($name)||!preg_match('/^[a-z][a-z0-9_]{0,63}$/',$name)||isset($seen[$name]))throw new \InvalidArgumentException('Duplicate or invalid action schema field.');
   self::fieldSpec($field,$depth);$seen[$name]=true;
  }
  return array_values($schema);
 }
 private static function fieldSpec(array $field,int $depth):void{
  if(array_diff(array_keys($field),['name','type','required','max_length','min','max','enum','max_items','items','fields'])||!isset($field['type']))throw new \InvalidArgumentException('Invalid nested action schema field.');
  $type=$field['type'];if(!in_array($type,['string','integer','number','boolean','date','enum','array','object'],true))throw new \InvalidArgumentException('Unsupported action schema type.');
  if(isset($field['required'])&&!is_bool($field['required']))throw new \InvalidArgumentException('Required must be boolean.');
  if(isset($field['max_length'])&&($type!=='string'||!is_int($field['max_length'])||$field['max_length']<1||$field['max_length']>10000))throw new \InvalidArgumentException('Invalid string length constraint.');
  if((isset($field['min'])||isset($field['max']))&&!in_array($type,['integer','number'],true))throw new \InvalidArgumentException('Numeric bounds require numeric fields.');
  if((isset($field['min'])&&!is_numeric($field['min']))||(isset($field['max'])&&!is_numeric($field['max'])))throw new \InvalidArgumentException('Numeric bounds must be numeric.');
  if(isset($field['min'],$field['max'])&&(float)$field['min']>(float)$field['max'])throw new \InvalidArgumentException('Minimum cannot exceed maximum.');
  if($type==='enum'){$options=$field['enum']??null;if(!is_array($options)||$options===[]||count($options)>100)throw new \InvalidArgumentException('Enum requires bounded server-owned options.');foreach($options as $option)if(!is_scalar($option))throw new \InvalidArgumentException('Enum options must be scalar.');if(count(array_unique($options,SORT_REGULAR))!==count($options))throw new \InvalidArgumentException('Enum options must be unique.');}
  elseif(isset($field['enum']))throw new \InvalidArgumentException('Enum options are only valid for enum fields.');
  if($type==='array'){
   if(isset($field['max_items'])&&(!is_int($field['max_items'])||$field['max_items']<1||$field['max_items']>100))throw new \InvalidArgumentException('Invalid array bound.');
   if(!is_array($field['items']??null)||$depth>=3)throw new \InvalidArgumentException('Array fields require a bounded item schema.');
   self::fieldSpec($field['items'],$depth+1);
  }elseif(isset($field['items'])||isset($field['max_items']))throw new \InvalidArgumentException('Array item constraints require array fields.');
  if($type==='object'){if(!is_array($field['fields']??null)||$depth>=3)throw new \InvalidArgumentException('Object fields require a bounded nested schema.');self::schema($field['fields'],$depth+1);}
  elseif(isset($field['fields']))throw new \InvalidArgumentException('Nested fields are only valid for object types.');
 }
 public function toArray():array{return ['id'=>$this->id,'version'=>$this->version,'product'=>$this->product,'title'=>$this->title,'description'=>$this->description,'category'=>$this->category,'permission'=>$this->permission,'entitlement'=>$this->entitlement,'input_schema'=>$this->inputSchema,'output_schema'=>$this->outputSchema,'sensitivity'=>$this->sensitivity,'confirmation'=>$this->confirmation,'idempotent'=>$this->idempotent,'retryable'=>$this->retryable,'timeout_seconds'=>$this->timeoutSeconds,'rate_limit'=>['max'=>$this->rateMax,'window'=>$this->rateWindow],'active'=>$this->active];}
}