<?php
declare(strict_types=1);
namespace App\Dashboard;
/** Exact product actions override shared actions; shared handlers still receive the real tenant/product context. */
final class DashboardActionRegistry
{
 /** @var array<string,array{definition:DashboardActionDefinition,handler:DashboardActionHandlerInterface}> */ private array $actions=[];
 public function register(DashboardActionDefinition $definition,DashboardActionHandlerInterface $handler):void{$key=$definition->product.':'.$definition->id;if(isset($this->actions[$key]))throw new \LogicException('Dashboard action is already registered.');$this->actions[$key]=['definition'=>$definition,'handler'=>$handler];}
 public function get(string $product,string $id):array{$entry=$this->actions[$product.':'.$id]??$this->actions['shared:'.$id]??null;if(!$entry)throw new \OutOfBoundsException('Dashboard action not found.');return $entry;}
 public function forProduct(string $product):array{$merged=[];foreach($this->actionsFor($product) as $entry)$merged[$entry['definition']->id]=$entry;foreach($this->actionsFor('shared') as $entry)if(!isset($merged[$entry['definition']->id]))$merged[$entry['definition']->id]=$entry;return array_values(array_map(static fn($v)=>$v['definition'],$merged));}
 private function actionsFor(string $product):array{return array_values(array_filter($this->actions,static fn($v)=>$v['definition']->product===$product));}
}