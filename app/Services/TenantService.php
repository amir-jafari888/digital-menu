<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Database;
final class TenantService {
    public function create(int $ownerUserId,string $name,string $slug,string $industrySlug): int {
        $name=trim($name); $slug=strtolower(trim($slug));
        if ($ownerUserId<1||$name===''||mb_strlen($name)>120||!preg_match('/^[a-z0-9][a-z0-9-]{1,58}[a-z0-9]$/',$slug)) throw new \InvalidArgumentException('Invalid tenant identity.');
        if (!Database::scalar(\"SELECT id FROM users WHERE id=? AND status='active' AND role<>'super_admin'\", [$ownerUserId])) throw new \\DomainException('Active non-platform owner account required.');
        $industry=Database::one("SELECT id FROM industries WHERE slug=? AND status<>'disabled' LIMIT 1",[$industrySlug]);
        if (!$industry) throw new \DomainException('Industry unavailable.');
        $pdo=Database::pdo(); $pdo->beginTransaction();
        try {
            $id=Database::insert("INSERT INTO tenants (name,slug,category,status,industry_id) VALUES (?,?,'other','pending',?)",[$name,$slug,(int)$industry['id']]);
            $mid=Database::insert("INSERT INTO tenant_memberships (tenant_id,user_id,status,joined_at) VALUES (?,?,'active',NOW())",[$id,$ownerUserId]);
            $rid=(int)Database::scalar("SELECT id FROM roles WHERE tenant_id IS NULL AND slug='owner' LIMIT 1");
            if (!$rid) throw new \RuntimeException('Owner role seed missing.');
            Database::run('INSERT INTO membership_roles (membership_id,role_id) VALUES (?,?)',[$mid,$rid]);
            Database::run("INSERT INTO audit_events (tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES (?,?,'tenant.created','tenant',?,?)",[$id,$ownerUserId,$id,json_encode(['industry'=>$industrySlug],JSON_THROW_ON_ERROR)]);
            $pdo->commit(); return $id;
        } catch (\Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
    }
    public function setStatus(int $tenantId,string $status,int $actorUserId): void {
        if (!in_array($status,['pending','active','suspended'],true)) throw new \InvalidArgumentException('Invalid tenant status.');
        Database::run('UPDATE tenants SET status=? WHERE id=?',[$status,$tenantId]);
        Database::run("INSERT INTO audit_events (tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES (?,?,'tenant.status_changed','tenant',?,?)",[$tenantId,$actorUserId,$tenantId,json_encode(['status'=>$status],JSON_THROW_ON_ERROR)]);
    }
}