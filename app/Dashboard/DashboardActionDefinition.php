<?php
declare(strict_types=1);
namespace App\Dashboard;

/** Immutable, server-owned action contract. It contains data only, never executable client input. */
final class DashboardActionDefinition
{
    private const KEYS = ['id','version','product','title','description','category','permission','entitlement','input_schema','output_schema','sensitivity','confirmation','idempotent','retryable','timeout_seconds','rate_limit','active'];
    private function __construct(
        public readonly string $id, public readonly int $version, public readonly string $product,
        public readonly string $title, public readonly string $description, public readonly string $category,
        public readonly string $permission, public readonly ?string $entitlement,
        public readonly array $inputSchema, public readonly array $outputSchema,
        public readonly string $sensitivity, public readonly bool $confirmation,
        public readonly bool $idempotent, public readonly bool $retryable,
        public readonly int $timeoutSeconds, public readonly int $rateMax,
        public readonly int $rateWindow, public readonly bool $active
    ) {}
    public static function fromArray(array $v): self
    {
        foreach (array_keys($v) as $key) if (!in_array($key,self::KEYS,true)) throw new \InvalidArgumentException('Unknown action definition property: '.$key);
        foreach (['id','product','title','permission','input_schema'] as $key) if (!array_key_exists($key,$v)) throw new \InvalidArgumentException('Missing action property: '.$key);
        $id=(string)$v['id']; $product=(string)$v['product']; $permission=(string)$v['permission'];
        foreach ([$id,$product,$permission] as $value) if ($value===''||strlen($value)>120||!preg_match('/^[a-z0-9][a-z0-9._-]*$/',$value)) throw new \InvalidArgumentException('Invalid action identifier or scope.');
        $version=$v['version']??1; $timeout=$v['timeout_seconds']??10;
        if (!is_int($version)||$version<1||$version>100||!is_int($timeout)||$timeout<1||$timeout>30) throw new \InvalidArgumentException('Invalid action version or timeout.');
        $schema=$v['input_schema']; if (!is_array($schema)||count($schema)>80) throw new \InvalidArgumentException('Invalid action input schema.');
        $seen=[];
        foreach($schema as $field){ if(!is_array($field)||array_diff(array_keys($field),['name','type','required','max_length','min','max','enum'])||!isset($field['name'],$field['type'])) throw new \InvalidArgumentException('Invalid action field schema.');
            $name=(string)$field['name']; if(!preg_match('/^[a-z][a-z0-9_]{0,63}$/',$name)||isset($seen[$name])) throw new \InvalidArgumentException('Duplicate or invalid action input field.'); $seen[$name]=true;
            if(!in_array($field['type'],['string','integer','number','boolean','date','enum','array'],true)) throw new \InvalidArgumentException('Unsupported action input type.');
            if(isset($field['max_length'])&&(!is_int($field['max_length'])||$field['max_length']<1||$field['max_length']>10000)) throw new \InvalidArgumentException('Invalid input length bound.');
            if($field['type']==='enum'&&(!is_array($field['enum']??null)||$field['enum']===[]||count($field['enum'])>100)) throw new \InvalidArgumentException('Enum inputs require server-owned options.');
        }
        $sensitivity=$v['sensitivity']??'normal'; if(!in_array($sensitivity,['normal','sensitive','destructive'],true)) throw new \InvalidArgumentException('Invalid action sensitivity.');
        $rate=$v['rate_limit']??['max'=>20,'window'=>60]; if(!is_array($rate)||!is_int($rate['max']??null)||!is_int($rate['window']??null)||$rate['max']<1||$rate['max']>1000||$rate['window']<1||$rate['window']>86400) throw new \InvalidArgumentException('Invalid action rate limit.');
        $entitlement=$v['entitlement']??null; if($entitlement!==null&&(!is_string($entitlement)||$entitlement===''||strlen($entitlement)>120)) throw new \InvalidArgumentException('Invalid action entitlement.');
        return new self($id,$version,$product,(string)$v['title'],(string)($v['description']??''),(string)($v['category']??'operations'),$permission,$entitlement,$schema,is_array($v['output_schema']??null)?$v['output_schema']:[], $sensitivity,(bool)($v['confirmation']??($sensitivity==='destructive')),(bool)($v['idempotent']??true),(bool)($v['retryable']??false),$timeout,$rate['max'],$rate['window'],(bool)($v['active']??true));
    }
    public function toArray(): array { return ['id'=>$this->id,'version'=>$this->version,'product'=>$this->product,'title'=>$this->title,'description'=>$this->description,'category'=>$this->category,'permission'=>$this->permission,'entitlement'=>$this->entitlement,'input_schema'=>$this->inputSchema,'output_schema'=>$this->outputSchema,'sensitivity'=>$this->sensitivity,'confirmation'=>$this->confirmation,'idempotent'=>$this->idempotent,'retryable'=>$this->retryable,'timeout_seconds'=>$this->timeoutSeconds,'rate_limit'=>['max'=>$this->rateMax,'window'=>$this->rateWindow],'active'=>$this->active]; }
}