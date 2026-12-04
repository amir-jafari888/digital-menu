<?php
declare(strict_types=1);
namespace App\Dashboard;
final class DashboardActionRegistry
{
 /** @var array<string,array{definition:DashboardActionDefinition,handler:DashboardActionHandlerInterface}> */ private array $actions=[];
 public function register(DashboardActionDefinition $definition,DashboardActionHandlerInterface $handler):void{$key=$definition->product.':'.$definition->id;if(isset($this->actions[$key]))throw new \LogicException('Dashboard action is already registered.');$this->actions[$key]=['definition'=>$definition,'handler'=>$handler];}
 public function get(string $product,string $id):array{$entry=$this->actions[$product.':'.$id]??null;if(!$entry)throw new \OutOfBoundsException('Dashboard action not found.');return $entry;}
 public function forProduct(string $product):array{return array_values(array_map(static fn($v)=>$v['definition'],$this->actionsFor($product)));}
 private function actionsFor(string $product):array{return array_filter($this->actions,static fn($v)=>$v['definition']->product===$product);}
}