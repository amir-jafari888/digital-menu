<?php
declare(strict_types=1);
namespace App\Dashboard;
use App\Core\Database;
use App\Core\Logger;
use App\Core\RateLimiter;
use App\Core\TenantContext;
use App\Services\AuthorizationService;
use App\Services\EntitlementService;
use App\Services\ProductAccessService;
final class DashboardActionExecutor
{
 public function __construct(private readonly DashboardActionRegistry $registry,private readonly DashboardActionValidator $validator=new DashboardActionValidator(),private readonly ProductAccessService $products=new ProductAccessService(),private readonly AuthorizationService $auth=new AuthorizationService(),private readonly EntitlementService $entitlements=new EntitlementService(),private readonly DashboardActionIdempotencyStore $keys=new DashboardActionIdempotencyStore(),private readonly DashboardActionConfirmationService $confirmations=new DashboardActionConfirmationService()){}
 public function validate(TenantContext $tenant,DashboardActionDefinition $d,array $input):array{$this->authorize($tenant,$d);return $this->validator->validate($d,$input);}
 public function confirmation(TenantContext $tenant,DashboardActionDefinition $d,array $input,string $requestId):string{$product=$this->authorize($tenant,$d);if(!$d->confirmation)throw new \DomainException('This action does not require confirmation.');$v=$this->validator->validate($d,$input);if(!$v['valid'])throw new \InvalidArgumentException('Action input is invalid.');$c=DashboardActionContext::fromTenant($tenant,$product,$d->id,$requestId);return $this->confirmations->issue($c,$this->payloadHash($d,$v['values']));}
 public function execute(TenantContext $tenant,DashboardActionDefinition $d,array $input,string $requestId,string $idempotencyKey='',string $confirmationToken=''):DashboardActionResult{
  $start=microtime(true);$product=$this->authorize($tenant,$d);if(function_exists('set_time_limit'))@set_time_limit($d->timeoutSeconds);
  $validated=$this->validator->validate($d,$input);if(!$validated['valid'])return DashboardActionResult::failure('invalid','Action input is invalid.',$validated['errors'],$requestId);
  $context=DashboardActionContext::fromTenant($tenant,$product,$d->id,$requestId);$payloadHash=$this->payloadHash($d,$validated['values']);
  // Apply throttling before consuming a one-time confirmation so a 429 never burns the user's token.
  $limit=RateLimiter::attempt('dashboard-action:'.$tenant->tenantId.':'.$tenant->userId.':'.$tenant->productId.':'.$tenant->branchId.':'.$d->id,$d->rateMax,$d->rateWindow);
  if(!$limit['allowed'])return DashboardActionResult::failure('rate_limited','Action rate limit exceeded.',['retry_after'=>(string)$limit['retry_after']],$requestId);
  if($d->idempotent){$state=$this->keys->begin($context,$idempotencyKey,$payloadHash);if($state['state']==='replayed'){if($d->confirmation&&$confirmationToken!=='')$this->confirmations->consume($context,$confirmationToken,$payloadHash);return DashboardActionResult::success($state['result'],$requestId);}if($state['state']!=='started')return DashboardActionResult::failure($state['state']==='conflict'?'conflict':'processing','An action with this idempotency key is already in progress or has a different payload.',[],$requestId);}
  if($d->confirmation&&!$this->confirmations->consume($context,$confirmationToken,$payloadHash)){if($d->idempotent)$this->keys->fail($context,$idempotencyKey,$payloadHash);return DashboardActionResult::failure('confirmation_required','A fresh confirmation is required.',[],$requestId);}
  try{$entry=$this->registry->get($product,$d->id);$result=$entry['handler']->execute($context,$validated['values']);try{$output=$this->validator->validateOutput($d,$result);}catch(\InvalidArgumentException $error){throw new \UnexpectedValueException('Action output violates its registered contract.',0,$error);}if(!$output['valid'])throw new \UnexpectedValueException('Action output violates its registered contract.');$safe=$this->sanitizeOutput($output['values']);
   Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'dashboard.action.executed','dashboard_action',null,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'action_id'=>$d->id,'version'=>$d->version,'request_id'=>$requestId,'duration_ms'=>(int)((microtime(true)-$start)*1000),'sensitivity'=>$d->sensitivity],JSON_THROW_ON_ERROR)]);
   // Mark replayable only after the audit record is written; unexpected failures stay processing.
   if($d->idempotent)$this->keys->complete($context,$idempotencyKey,$payloadHash,$safe);
   return DashboardActionResult::success($safe,$requestId);
  }catch(\InvalidArgumentException|\DomainException $e){if($d->idempotent)$this->keys->fail($context,$idempotencyKey,$payloadHash);return DashboardActionResult::failure('conflict',$e->getMessage(),[],$requestId);}
  catch(\Throwable $e){Logger::error('Dashboard action execution failed',['action'=>$d->id,'request_id'=>$requestId,'exception'=>$e::class]);return DashboardActionResult::failure('failed','Action execution failed.',[],$requestId);}
 }
 private function authorize(TenantContext $c,DashboardActionDefinition $d):string{if(!$d->active)throw new \OutOfBoundsException('Dashboard action is disabled.');if($c->branchId<1||$c->productId<1)throw new \DomainException('A selected branch and product are required.');$access=$this->products->assertOperational($c);$product=(string)($access['product']['slug']??'');if($product===''||($d->product!=='shared'&&$product!==$d->product))throw new \DomainException('Action does not belong to this product.');$registered=$this->registry->get($product,$d->id);if($registered['definition']!==$d)throw new \DomainException('Action definition is not the canonical server-registered definition.');$this->auth->require($c,$d->permission);if($d->entitlement!==null)$this->entitlements->require($c,$d->entitlement);return $product;}
 private function payloadHash(DashboardActionDefinition $d,array $values):string{return hash('sha256',json_encode(['version'=>$d->version,'input'=>$values],JSON_THROW_ON_ERROR));}
 private function sanitizeOutput(array $data):array{if(count($data)>100)throw new \UnexpectedValueException('Action output is too large.');$json=json_encode($data,JSON_THROW_ON_ERROR);if(strlen($json)>65536)throw new \UnexpectedValueException('Action output is too large.');return $data;}
}