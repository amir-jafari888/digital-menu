-- Reconcile capability release metadata from the set of actually published providers.
-- This is intentionally metadata-only: it does not publish modules or products.
UPDATE industry_capabilities
SET delivery_status='planned'
WHERE delivery_status='available'
  AND id NOT IN (
      SELECT published_capabilities.capability_id
      FROM (
          SELECT DISTINCT mc.capability_id
          FROM module_capabilities mc
          JOIN modules m ON m.id=mc.module_id
          WHERE mc.capability_mode IN ('provides','extends')
            AND m.status='published'
      ) AS published_capabilities
  );
