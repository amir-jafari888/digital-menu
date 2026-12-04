<?php
declare(strict_types=1);
namespace App\Dashboard;
final class DashboardActionValidator
{
 public function validate(DashboardActionDefinition $d,array $input):array{if(count($input)>80)throw new \InvalidArgumentException('Action payload contains too many fields.');try{$encoded=json_encode($input,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new \InvalidArgumentException('Action payload must be valid JSON data.',0,$error);}if(strlen($encoded)>65536)throw new \InvalidArgumentException('Action payload exceeds the 64 KB limit.');return $this->validateSchema($d->inputSchema,$input);}
 public function validateOutput(DashboardActionDefinition $d,array $output):array{if($d->outputSchema===[])return ['valid'=>true,'values'=>$output,'errors'=>[]];return $this->validateSchema($d->outputSchema,$output);}
 private function validateSchema(array $fields,array $input):array{
  if(count($input)>100)throw new \InvalidArgumentException('Action payload contains too many fields.');
  $schema=[];foreach($fields as $f)$schema[$f['name']]=$f;
  foreach(array_keys($input) as $key)if(!is_string($key)||!isset($schema[$key]))throw new \InvalidArgumentException('Unknown action payload field.');
  $values=[];$errors=[];
  foreach($schema as $name=>$field){$value=$input[$name]??null;if($value===null||$value===''){if(($field['required']??false)===true)$errors[$name]='required';continue;}
   [$valid,$normalized,$error]=$this->validateValue($field,$value);
   if(!$valid){$errors[$name]=$error??'invalid_value';continue;}
   if(isset($field['min'])&&is_numeric($normalized)&&(float)$normalized<(float)$field['min']){$errors[$name]='below_minimum';continue;}
   if(isset($field['max'])&&is_numeric($normalized)&&(float)$normalized>(float)$field['max']){$errors[$name]='above_maximum';continue;}
   $values[$name]=$normalized;
  }
  return ['valid'=>$errors===[],'values'=>$values,'errors'=>$errors];
 }
 private function validateValue(array $field,mixed $value):array{
  switch($field['type']){
   case 'string':if(!is_string($value)||mb_strlen($value)>(int)($field['max_length']??1000))return [false,null,'invalid_string'];$value=trim($value);if($value===''&&($field['required']??false))return [false,null,'required'];return [true,$value,null];
   case 'integer':if(filter_var($value,FILTER_VALIDATE_INT)===false)return [false,null,'invalid_integer'];return [true,(int)$value,null];
   case 'number':if(!is_numeric($value)||!is_finite((float)$value))return [false,null,'invalid_number'];return [true,(float)$value,null];
   case 'boolean':return is_bool($value)?[true,$value,null]:[false,null,'invalid_boolean'];
   case 'date':return is_string($value)&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$value)&&checkdate((int)substr($value,5,2),(int)substr($value,8,2),(int)substr($value,0,4))?[true,$value,null]:[false,null,'invalid_date'];
   case 'enum':return in_array($value,$field['enum'],true)?[true,$value,null]:[false,null,'invalid_option'];
   case 'object':
    if(!is_array($value)||($value!==[]&&array_is_list($value)))return [false,null,'invalid_object'];
    try{$nested=$this->validateSchema($field['fields'],$value);}catch(\InvalidArgumentException){return [false,null,'invalid_object'];}
    return $nested['valid']?[true,$nested['values'],null]:[false,null,'invalid_object'];
   case 'array':
    if(!is_array($value)||!array_is_list($value)||count($value)>(int)($field['max_items']??100))return [false,null,'invalid_array'];
    $normalized=[];foreach($value as $item){[$valid,$itemValue]=$this->validateValue($field['items'],$item);if(!$valid)return [false,null,'invalid_array_item'];$normalized[]=$itemValue;}
    return [true,$normalized,null];
  }
  return [false,null,'unsupported_type'];
 }
}