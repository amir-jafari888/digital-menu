<?php
declare(strict_types=1);
namespace App\Dashboard;
use App\Core\TenantContext;
use App\Services\IndustryVerticalService;
/** Actions Engine adapter; domain invariants remain in IndustryVerticalService. */
final class IndustryWorkflowActionHandler implements DashboardActionHandlerInterface
{
 public function execute(DashboardActionContext $context,array $input):array{
  $tenant=new TenantContext($context->tenantId,$context->userId,$context->membershipId,$context->branchId,$context->productId);
  $recordId=(int)($input['record_id']??0);$status=(string)($input['status']??'');
  (new IndustryVerticalService())->transition($tenant,$recordId,$status);
  return ['record_id'=>$recordId,'status'=>$status,'updated'=>true];
 }
}
