<?php
declare(strict_types=1);
namespace App\Dashboard;
use App\Core\TenantContext;
use App\Services\EducationService;
/** Real Education domain operations; no direct SQL or generic table mapping. */
final class EducationStudentActionHandler implements DashboardActionHandlerInterface
{
 public function __construct(private readonly string $operation){}
 public function execute(DashboardActionContext $c,array $input):array{
  $tenant=new TenantContext($c->tenantId,$c->userId,$c->membershipId,$c->branchId,$c->productId);$service=new EducationService();
  if($this->operation==='create')return ['student_id'=>$service->createStudent($tenant,$input)];
  $id=(int)($input['student_id']??0);if($id<1)throw new \InvalidArgumentException('A valid student id is required.');
  if($this->operation==='update'){$service->updateStudent($tenant,$id,$input);return ['student_id'=>$id,'updated'=>true];}
  if($this->operation==='archive'){$service->archiveStudent($tenant,$id);return ['student_id'=>$id,'archived'=>true];}
  throw new \LogicException('Unsupported Education student operation.');
 }
}