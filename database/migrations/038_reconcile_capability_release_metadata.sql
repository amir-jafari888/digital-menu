-- Reconcile capability release metadata using an aggregate provider view.
-- This is intentionally metadata-only: it does not publish modules or products.
UPDATE industry_capabilities ic
LEFT JOIN (
    SELECT mc.capability_id,
           SUM(CASE WHEN m.status='published' THEN 1 ELSE 0 END) AS published_provider_count
    FROM module_capabilities mc
    JOIN modules m ON m.id=mc.module_id
    WHERE mc.capability_mode IN ('provides','extends')
    GROUP BY mc.capability_id
) providers ON providers.capability_id=ic.id
SET ic.delivery_status='planned'
WHERE ic.delivery_status='available'
  AND COALESCE(providers.published_provider_count,0)=0;
