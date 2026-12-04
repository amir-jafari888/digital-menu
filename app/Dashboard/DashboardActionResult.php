<?php
declare(strict_types=1);
namespace App\Dashboard;
final class DashboardActionResult
{
 private function __construct(public readonly string $status,public readonly array $data=[],public readonly array $errors=[],public readonly ?string $message=null,public readonly ?string $requestId=null){}
 public static function success(array $data,string $requestId):self{return new self('success',$data,[] ,null,$requestId);}
 public static function failure(string $status,string $message,array $errors=[],?string $requestId=null):self{return new self($status,[],$errors,$message,$requestId);}
 public function toArray():array{return ['status'=>$this->status,'data'=>$this->data,'errors'=>$this->errors,'message'=>$this->message,'request_id'=>$this->requestId];}
}