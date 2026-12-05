<?php
declare(strict_types=1);
namespace App\Dashboard;
use App\Core\TenantContext;
use App\Services\IndustryVerticalService;
/** Forms Engine adapter for generic vertical record create/edit commands. */
final class IndustryWorkflowFormHandler implements DashboardFormActionHandlerInterface
{
 public function __construct(private readonly string $operation){if(!in_array($operation,['create','update'],true))throw new \InvalidArgumentException('Unsupported industry workflow form operation.');}
 public function create(TenantContext $context,array $values):array{if($this->operation!=='create')throw new \DomainException('This form does not support record creation.');return ['id'=>(new IndustryVerticalService())->create($context,$values)];}
 public function update(TenantContext $context,int $recordId,array $values):array{if($this->operation!=='update')throw new \DomainException('This form does not support record updates.');$record=(new IndustryVerticalService())->update($context,$recordId,$values);return ['id'=>$recordId,'updated'=>true,'status'=>(string)($record['status']??'')];}
 public function delete(TenantContext $context,int $recordId):void{throw new \DomainException('Generic industry workflow records cannot be deleted through the Forms Engine.');}
}
