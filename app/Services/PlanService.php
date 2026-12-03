<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class PlanService
{
    public function save(?int $id,int $productId,string $slug,string $name,string $description,int $monthlyPrice,int $yearlyPrice,int $sortOrder=0): int
    {
        if($productId<1||!preg_match('/^[a-z0-9][a-z0-9-]{1,38}[a-z0-9]$/',$slug)||trim($name)===''||$monthlyPrice<0||$yearlyPrice<0) {
            throw new \InvalidArgumentException('Invalid plan data.');
        }
        if(!Database::scalar('SELECT id FROM saas_products WHERE id=?',[$productId])) {
            throw new \DomainException('Product not found.');
        }
        if($id===null) {
            return Database::insert("INSERT INTO plans(product_id,slug,name,description,monthly_price,yearly_price,sort_order,is_active,status) VALUES(?,?,?,?,?,?,?,1,'development')",[$productId,$slug,$name,$description,$monthlyPrice,$yearlyPrice,$sortOrder]);
        }
        if(!Database::scalar('SELECT id FROM plans WHERE id=?',[$id])) {
            throw new \DomainException('Plan not found.');
        }
        Database::run('UPDATE plans SET product_id=?,slug=?,name=?,description=?,monthly_price=?,yearly_price=?,sort_order=?,version=version+1 WHERE id=?',[$productId,$slug,$name,$description,$monthlyPrice,$yearlyPrice,$sortOrder,$id]);
        return $id;
    }

    public function setEntitlements(int $planId,array $entitlements): void
    {
        if(!Database::scalar('SELECT id FROM plans WHERE id=?',[$planId])) {
            throw new \DomainException('Plan not found.');
        }
        $pdo=Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::run('DELETE FROM plan_entitlements WHERE plan_id=?',[$planId]);
            foreach($entitlements as $key=>$value) {
                if(!is_string($key)||!preg_match('/^[a-z][a-z0-9_.-]{1,118}$/',$key)) {
                    throw new \InvalidArgumentException('Invalid feature key.');
                }
                $feature=Database::one('SELECT value_type FROM features WHERE feature_key=?',[$key]);
                if(!$feature) {
                    throw new \DomainException('Feature not registered: '.$key);
                }
                if($feature['value_type']==='boolean'&&!is_bool($value)) {
                    throw new \InvalidArgumentException('Boolean entitlement requires a boolean value.');
                }
                if($feature['value_type']==='integer'&&(!is_int($value)||$value<0)) {
                    throw new \InvalidArgumentException('Integer entitlement requires a non-negative integer.');
                }
                if($feature['value_type']==='json'&&(!is_array($value)||array_is_list($value))) {
                    throw new \InvalidArgumentException('JSON entitlement requires an object-shaped array.');
                }
                Database::run('INSERT INTO plan_entitlements(plan_id,feature_key,value_json) VALUES(?,?,?)',[$planId,$key,json_encode($value,JSON_THROW_ON_ERROR)]);
            }
            Database::run('UPDATE plans SET version=version+1 WHERE id=?',[$planId]);
            $planState=Database::one('SELECT p.status,i.slug AS industry_slug FROM plans p JOIN saas_products pr ON pr.id=p.product_id JOIN industries i ON i.id=pr.industry_id WHERE p.id=?',[$planId]);
            if($planState&&$planState['status']==='published'&&$planState['industry_slug']!=='other')$this->assertEntitlementsComplete($planId);
            $pdo->commit();
        } catch(\Throwable $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $e;
        }
    }

    /**
     * A published plan must explicitly decide every required module and
     * capability gate in its resolved product composition.
     */
    public function assertEntitlementsComplete(int $planId): void
    {
        $plan=Database::one('SELECT p.product_id,i.slug AS industry_slug FROM plans p JOIN saas_products pr ON pr.id=p.product_id JOIN industries i ON i.id=pr.industry_id WHERE p.id=?',[$planId]);
        if(!$plan)throw new \\DomainException('Plan not found.');
        if($plan['industry_slug']==='other')return;
        $composition=(new RegistryService())->validateProductComposition((int)$plan['product_id']);
        if(!$composition['valid'])throw new \\DomainException('Product composition is invalid: '.implode('; ',$composition['errors']));
        foreach($composition['modules'] as $module) {
            $moduleId=(int)$module['module_id'];
            $keys=Database::all('SELECT feature_key FROM module_entitlements WHERE module_id=? AND is_required=1',[$moduleId]);
            foreach($keys as $row) {
                if(!Database::scalar('SELECT plan_id FROM plan_entitlements WHERE plan_id=? AND feature_key=?',[$planId,(string)$row['feature_key']])) {
                    throw new \\DomainException('Plan is missing required module entitlement: '.(string)$row['feature_key']);
                }
            }
            $capabilities=Database::all(
                'SELECT DISTINCT ic.entitlement_key FROM module_capabilities mc
                 JOIN industry_capabilities ic ON ic.id=mc.capability_id
                 WHERE mc.module_id=? AND ic.industry_id=? AND ic.entitlement_key IS NOT NULL',
                [$moduleId,(int)Database::scalar('SELECT industry_id FROM saas_products WHERE id=?',[(int)$plan['product_id']])]
            );
            foreach($capabilities as $row) {
                if(!Database::scalar('SELECT plan_id FROM plan_entitlements WHERE plan_id=? AND feature_key=?',[$planId,(string)$row['entitlement_key']])) {
                    throw new \\DomainException('Plan is missing capability entitlement: '.(string)$row['entitlement_key']);
                }
            }
        }
    }

    public function setStatus(int $planId,string $status,bool $active=true): void
    {
        if(!in_array($status,['development','testing','published','disabled'],true)) {
            throw new \InvalidArgumentException('Invalid plan status.');
        }
        $plan=Database::one('SELECT p.product_id,pr.status AS product_status,i.slug AS industry_slug,i.status AS industry_status FROM plans p JOIN saas_products pr ON pr.id=p.product_id JOIN industries i ON i.id=pr.industry_id WHERE p.id=?',[$planId]);
        if(!$plan) {
            throw new \DomainException('Plan not found.');
        }
        if($status==='published') {
            if($plan['product_status']!=='published'||$plan['industry_status']!=='published') {
                throw new \DomainException('Product and industry must be explicitly published before the plan.');
            }
            if($plan['industry_slug']!=='other') {
            $composition=(new RegistryService())->validateProductComposition((int)$plan['product_id']);
            if(!$composition['valid']) {
                throw new \DomainException('Product composition is invalid: '.implode('; ',$composition['errors']));
            }
            foreach($composition['modules'] as $module) {
                if($module['status']!=='published') {
                    throw new \DomainException('Every product module must be published before the plan.');
                }
                $moduleId=(int)$module['module_id'];
                $requiredKeys=Database::all('SELECT feature_key FROM module_entitlements WHERE module_id=? AND is_required=1',[$moduleId]);
                foreach($requiredKeys as $required) {
                    if(!Database::scalar('SELECT plan_id FROM plan_entitlements WHERE plan_id=? AND feature_key=?',[$planId,(string)$required['feature_key']])) {
                        throw new \DomainException('Plan is missing required module entitlement: '.(string)$required['feature_key']);
                    }
                }
                $capabilityKeys=Database::all(
                    'SELECT DISTINCT ic.entitlement_key FROM module_capabilities mc
                     JOIN industry_capabilities ic ON ic.id=mc.capability_id
                     WHERE mc.module_id=? AND ic.industry_id=? AND ic.entitlement_key IS NOT NULL',
                    [$moduleId,(int)Database::scalar('SELECT industry_id FROM saas_products WHERE id=?',[(int)$plan['product_id']])]
                );
                foreach($capabilityKeys as $capability) {
                    if(!Database::scalar('SELECT plan_id FROM plan_entitlements WHERE plan_id=? AND feature_key=?',[$planId,(string)$capability['entitlement_key']])) {
                        throw new \DomainException('Plan is missing capability entitlement: '.(string)$capability['entitlement_key']);
                    }
                }
            }
            }
        }
        Database::run('UPDATE plans SET status=?,is_active=?,version=version+1 WHERE id=?',[$status,$active?1:0,$planId]);
    }

    public function registerFeature(string $key,string $name,string $type='boolean'): void
    {
        if(!preg_match('/^[a-z][a-z0-9_.-]{1,118}$/',$key)||trim($name)===''||!in_array($type,['boolean','integer','json'],true)) {
            throw new \InvalidArgumentException('Invalid feature.');
        }
        $existing=Database::one('SELECT value_type FROM features WHERE feature_key=?',[$key]);
        if($existing&&$existing['value_type']!==$type) {
            $used=(int)Database::scalar('SELECT COUNT(*) FROM plan_entitlements WHERE feature_key=?',[$key])
                +(int)Database::scalar('SELECT COUNT(*) FROM subscription_entitlements WHERE feature_key=?',[$key]);
            if($used>0) {
                throw new \DomainException('A feature type cannot change after it has been used by a plan or subscription snapshot.');
            }
        }
        Database::run('INSERT INTO features(feature_key,name,value_type) VALUES(?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name)',[$key,$name,$type]);
    }
}
