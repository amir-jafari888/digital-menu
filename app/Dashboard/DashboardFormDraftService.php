<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\Database;
use App\Core\Env;
use App\Core\TenantContext;
use App\Services\AuthorizationService;
use App\Services\EntitlementService;
use App\Services\ProductAccessService;

/** Owner-scoped encrypted draft persistence. Disabled unless an explicit TTL is configured. */
final class DashboardFormDraftService
{
    private const SCHEMA_VERSION = 1;
    private const MAX_PAYLOAD_BYTES = 65536;

    private DashboardFormDraftCipher $cipher;
    private int $ttl;

    public function __construct(?DashboardFormDraftCipher $cipher = null, ?int $ttlSeconds = null)
    {
        $key = Env::get('APP_KEY', '');
        $this->cipher = $cipher ?? new DashboardFormDraftCipher((string) $key);
        $ttl = $ttlSeconds ?? (int) Env::get('DASHBOARD_FORM_DRAFT_TTL_SECONDS', '0');
        if ($ttl < 300 || $ttl > 2592000) {
            throw new \RuntimeException('DASHBOARD_FORM_DRAFT_TTL_SECONDS must be explicitly configured between 300 and 2592000.');
        }
        $this->ttl = $ttl;
    }

    public function save(TenantContext $context, DashboardFormDefinition $definition, array $values, ?string $draftId = null): string
    {
        $this->assertScope($context, $definition);
        $this->assertDraftShape($definition->fields, $values);
        $json = json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (strlen($json) > self::MAX_PAYLOAD_BYTES) {
            throw new \InvalidArgumentException('Draft payload exceeds the allowed size.');
        }

        $id = $draftId ?? bin2hex(random_bytes(16));
        if (!preg_match('/^[a-f0-9]{32}$/', $id)) throw new \InvalidArgumentException('Draft identifier is invalid.');
        $aad = $this->aad($context, $definition, $id);
        $sealed = $this->cipher->encrypt($json, $aad);
        $expires = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify('+'.$this->ttl.' seconds')->format('Y-m-d H:i:s');

        if ($draftId !== null) {
            $existing = Database::one(
                'SELECT id FROM dashboard_form_drafts WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND user_id=? AND form_id=? AND expires_at>UTC_TIMESTAMP()',
                [$id, $context->tenantId, $context->productId, $context->branchId, $context->userId, $definition->id]
            );
            if (!$existing) throw new \DomainException('Draft not found in the current owner and branch scope.');
            Database::run(
                'UPDATE dashboard_form_drafts SET schema_version=?,payload_ciphertext=?,nonce=?,auth_tag=?,expires_at=?,updated_at=UTC_TIMESTAMP() WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND user_id=?',
                [self::SCHEMA_VERSION, $sealed['ciphertext'], $sealed['nonce'], $sealed['tag'], $expires, $id, $context->tenantId, $context->productId, $context->branchId, $context->userId]
            );
        } else {
            Database::insert(
                'INSERT INTO dashboard_form_drafts(id,tenant_id,product_id,branch_id,user_id,form_id,schema_version,payload_ciphertext,nonce,auth_tag,expires_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
                [$id, $context->tenantId, $context->productId, $context->branchId, $context->userId, $definition->id, self::SCHEMA_VERSION, $sealed['ciphertext'], $sealed['nonce'], $sealed['tag'], $expires]
            );
        }
        return $id;
    }

    public function load(TenantContext $context, DashboardFormDefinition $definition, string $draftId): array
    {
        $this->assertScope($context, $definition);
        if (!preg_match('/^[a-f0-9]{32}$/', $draftId)) throw new \InvalidArgumentException('Draft identifier is invalid.');
        $row = Database::one(
            'SELECT schema_version,payload_ciphertext,nonce,auth_tag FROM dashboard_form_drafts WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND user_id=? AND form_id=? AND expires_at>UTC_TIMESTAMP()',
            [$draftId, $context->tenantId, $context->productId, $context->branchId, $context->userId, $definition->id]
        );
        if (!$row) throw new \OutOfBoundsException('Draft not found or expired.');
        if ((int) $row['schema_version'] !== self::SCHEMA_VERSION) throw new \DomainException('Draft schema version is no longer supported.');
        $plain = $this->cipher->decrypt((string) $row['payload_ciphertext'], (string) $row['nonce'], (string) $row['auth_tag'], $this->aad($context, $definition, $draftId));
        $values = json_decode($plain, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($values)) throw new \UnexpectedValueException('Stored draft payload is invalid.');
        $this->assertDraftShape($definition->fields, $values);
        return $values;
    }

    public function delete(TenantContext $context, DashboardFormDefinition $definition, string $draftId): void
    {
        $this->assertScope($context, $definition);
        if (!preg_match('/^[a-f0-9]{32}$/', $draftId)) throw new \InvalidArgumentException('Draft identifier is invalid.');
        Database::run(
            'DELETE FROM dashboard_form_drafts WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND user_id=? AND form_id=?',
            [$draftId, $context->tenantId, $context->productId, $context->branchId, $context->userId, $definition->id]
        );
    }

    public function purgeExpired(int $limit = 500): int
    {
        $limit = max(1, min(5000, $limit));
        return Database::run('DELETE FROM dashboard_form_drafts WHERE expires_at<=UTC_TIMESTAMP() ORDER BY expires_at LIMIT '.$limit)->rowCount();
    }

    private function assertScope(TenantContext $context, DashboardFormDefinition $definition): void
    {
        if (!$definition->supportsDrafts) throw new \\DomainException('Drafts are disabled for this form.');
        if ($context->tenantId < 1 || $context->userId < 1 || $context->productId < 1 || $context->branchId < 1) {
            throw new \\DomainException('A selected tenant, product and branch are required for drafts.');
        }
        $access = (new ProductAccessService())->assertOperational($context);
        if (($access['product']['slug'] ?? null) !== $definition->product) {
            throw new \\DomainException('Draft form does not belong to the current product.');
        }
        (new AuthorizationService())->require($context, $definition->permission);
        if ($definition->entitlement !== null) {
            (new EntitlementService())->require($context, $definition->entitlement);
        }
    }

    private function aad(TenantContext $context, DashboardFormDefinition $definition, string $id): string
    {
        return implode(':', [$context->tenantId, $context->productId, $context->branchId, $context->userId, $definition->product, $definition->id, $id, self::SCHEMA_VERSION]);
    }

    private function assertDraftShape(array $fields, array $values): void
    {
        $byName = [];
        foreach ($fields as $field) $byName[$field['name']] = $field;
        foreach ($values as $name => $value) {
            if (!is_string($name) || !isset($byName[$name])) throw new \InvalidArgumentException('Draft contains an unknown field.');
            $field = $byName[$name];
            if ($field['type'] === 'group') {
                if (!is_array($value) || !array_is_list($value) || count($value) > $field['max_items']) throw new \InvalidArgumentException('Draft repeating group is invalid.');
                foreach ($value as $item) {
                    if (!is_array($item)) throw new \InvalidArgumentException('Draft repeating group item is invalid.');
                    $this->assertDraftShape($field['fields'], $item);
                }
            } elseif (is_array($value) || is_object($value) || is_resource($value)) {
                throw new \InvalidArgumentException('Draft field value must be scalar.');
            }
        }
    }
}
