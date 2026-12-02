<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;
final class RegistryService {
    private const STATES=['development','testing','published','disabled'];
    public function saveIndustry(string $slug,string $name,string $description=''):int {
        $this->identity($slug,$name);
        Database::run('INSERT INTO industries(slug,name,description,status) VALUES(?,?,?,\'development\') ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description)',[$slug,$name,$description]);
        return (int)Database::scalar('SELECT id FROM industries WHERE slug=?',[$slug]);
    }
    public function saveProduct(int $industryId,string $slug,string $name,string $description=''):int {
        $this->identity($slug,$name);
        if(!Database::scalar('SELECT id FROM industries WHERE id=?',[$industryId]))throw new \DomainException('Industry not found.');
        Database::run('INSERT INTO products(industry_id,slug,name,description,status) VALUES(?,?,?,?,\'development\') ON DUPLICATE KEY UPDATE industry_id=VALUES(industry_id),name=VALUES(name),description=VALUES(description)',[$industryId,$slug,$name,$description]);
        return (int)Database::scalar('SELECT id FROM products WHERE slug=?',[$slug]);
    }
    public function registerModule(string $slug,string $name,string $version,array $manifest):int {
        $this->identity($slug,$name);
        if(!preg_match('/^\d+\.\d+\.\d+$/',$version))throw new \InvalidArgumentException('Module version must be semantic.');
        foreach(['permissions','entitlements','routes','industry'] as $key) if(isset($manifest[$key])&&!is_array($manifest[$key])&&$key!=='industry')throw new \InvalidArgumentException('Invalid module manifest.');
        Database::run('INSERT INTO modules(slug,name,version,status,manifest_json) VALUES(?,?,?,\'development\',?) ON DUPLICATE KEY UPDATE name=VALUES(name),version=VALUES(version),manifest_json=VALUES(manifest_json)',[$slug,$name,$version,json_encode($manifest,JSON_THROW_ON_ERROR)]);
        return (int)Database::scalar('SELECT id FROM modules WHERE slug=?',[$slug]);
    }
    public function attachModule(int $productId,int $moduleId,bool $required=false):void {
        Database::run('INSERT INTO product_modules(product_id,module_id,is_required) VALUES(?,?,?) ON DUPLICATE KEY UPDATE is_required=VALUES(is_required)',[$productId,$moduleId,$required?1:0]);
    }
    public function setStatus(string $entity,int $id,string $status):void {
        if(!in_array($status,self::STATES,true)||!in_array($entity,['industries','products','modules'],true))throw new \InvalidArgumentException('Invalid registry state.');
        if (!Database::scalar('SELECT id FROM '.$entity.' WHERE id=?', [$id])) throw new \\DomainException('Registry entity not found.');
        Database::run('UPDATE '.$entity.' SET status=? WHERE id=?', [$status, $id]);
    }
    private function identity(string $slug,string $name):void {
        if(!preg_match('/^[a-z][a-z0-9-]{1,78}[a-z0-9]$/',$slug)||trim($name)===''||mb_strlen($name)>120)throw new \InvalidArgumentException('Invalid registry identity.');
    }
}