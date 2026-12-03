-- Phase 4.6: SaaS Core product integration, quota contracts and truthful capability release state.
-- Additive and replay-safe. Commercial quota values are intentionally NOT seeded.

SET @menuchi_ddl = IF(
    (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='subscriptions' AND index_name='idx_subscriptions_product_access')=0,
    'CREATE INDEX idx_subscriptions_product_access ON subscriptions(tenant_id,product_id,status,starts_at,ends_at)',
    'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;

INSERT IGNORE INTO features(feature_key,name,value_type,description) VALUES
('core.limits.branches','حداکثر شعب','integer','Tenant-wide branch count; value must be approved in the commercial plan.'),
('core.limits.members','حداکثر اعضای کسب‌وکار','integer','Tenant-wide active membership count; value must be approved in the commercial plan.'),
('core.limits.customers','حداکثر مشتریان','integer','Product-wide CRM customer count.'),
('core.limits.staff','حداکثر نیروها','integer','Product-wide workforce profile count.'),
('core.limits.resources','حداکثر منابع','integer','Product-wide resource count.'),
('core.limits.bookings','حداکثر رزروها','integer','Product-wide booking count.'),
('core.limits.documents','حداکثر اسناد','integer','Product-wide secure document count.'),
('core.limits.notifications_monthly','سقف پیام ماهانه','integer','Product-wide monthly notification enqueue count.'),
('core.limits.inventory_items','حداکثر اقلام انبار','integer','Product-wide inventory item count.'),
('core.limits.industry_records','حداکثر رکوردهای عملیاتی','integer','Product-wide Phase 4.5 domain record count.');

-- Give every registered industry capability its own boolean entitlement gate.
-- Plan values remain unset until commercial packaging is explicitly approved.
INSERT IGNORE INTO features(feature_key,name,value_type,description)
SELECT CONCAT('capability.',i.slug,'.',ic.capability_key,'.enabled'),
       CONCAT('قابلیت: ',ic.name),
       'boolean',
       CONCAT('Capability entitlement for ',i.slug,':',ic.capability_key)
FROM industry_capabilities ic
JOIN industries i ON i.id=ic.industry_id
WHERE i.slug<>'other';

UPDATE industry_capabilities ic
JOIN industries i ON i.id=ic.industry_id
SET ic.entitlement_key=CONCAT('capability.',i.slug,'.',ic.capability_key,'.enabled')
WHERE i.slug<>'other' AND ic.entitlement_key IS NULL;

-- A capability must not claim availability when it has no published provider.
-- Product and module states are intentionally left untouched in development.
UPDATE industry_capabilities
SET delivery_status='planned'
WHERE delivery_status='available'
  AND NOT EXISTS (
      SELECT 1
      FROM module_capabilities mc
      JOIN modules m ON m.id=mc.module_id
      WHERE mc.capability_id=industry_capabilities.id
        AND mc.capability_mode IN ('provides','extends')
        AND m.status='published'
  );
