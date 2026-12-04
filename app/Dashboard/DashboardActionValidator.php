<?php
declare(strict_types=1);
namespace App\Dashboard;
final class DashboardActionValidator
{
 public function validate(DashboardActionDefinition $d,array $input):array{
  if(count($input)>80)throw new \InvalidArgumentException('Action payload contains too many fields.');
  return $this->validateSchema($d->inputSchema,$input);
 }
 public function validateOutput(DashboardActionDefinition $d,array $output):array{
  if($d->outputSchema===[])return ['valid'=>true,'values'=>$output,'errors'=>[]];
  return $this->validateSchema($d->outputSchema,$output);
 }
 private function validateSchema(array $fields,array $input):array{
  if(count($input)>100)throw new \InvalidArgumentException('Action payload contains too many fields.');
  $schema=[];foreach($fields as $f)$schema[$f['name']]=$f;
  foreach(array_keys($input) as $key)if(!is_string($key)||!isset($schema[$key]))throw new \InvalidArgumentException('Unknown action payload field.');
  $values=[];$errors=[];
  foreach($schema as $name=>$f){
   $v=$input[$name]??null;
   if($v===null||$v===''){if(($f['required']??false)===true)$errors[$name]='required';continue;}
   $error=null;
   switch($f['type']){
    case 'string':
     if(!is_string($v)||mb_strlen($v)>(int)($f['max_length']??1000))$error='invalid_string';
     else{$v=trim($v);if($v===''&&($f['required']??false))$error='required';}
     break;
    case 'integer':
     if(filter_var($v,FILTER_VALIDATE_INT)===false)$error='invalid_integer';else $v=(int)$v;
     break;
    case 'number':
     if(!is_numeric($v)||!is_finite((float)$v))$error='invalid_number';else $v=(float)$v;
     break;
    case 'boolean':
     if(!is_bool($v))$error='invalid_boolean';
     break;
    case 'date':
     if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$v)||!checkdate((int)substr($v,5,2),(int)substr($v,8,2),(int)substr($v,0,4)))$error='invalid_date';
     break;
    case 'enum':
     if(!in_array($v,$f['enum'],true))$error='invalid_option';
     break;
    case 'array':
     if(!is_array($v)||count($v)>(int)($f['max_items']??100))$error='invalid_array';
     else foreach($v as $item)if(!is_scalar($item)&&$item!==null){$error='invalid_array_item';break;}
     break;
   }
   if($error!==null){$errors[$name]=$error;continue;}
   if(isset($f['min'])&&is_numeric($v)&&(float)$v<(float)$f['min']){$errors[$name]='below_minimum';continue;}
   if(isset($f['max'])&&is_numeric($v)&&(float)$v>(float)$f['max']){$errors[$name]='above_maximum';continue;}
   $values[$name]=$v;
  }
  return ['valid'=>$errors===[],'values'=>$values,'errors'=>$errors];
 }
}