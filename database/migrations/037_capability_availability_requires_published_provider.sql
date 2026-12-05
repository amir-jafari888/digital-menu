-- Keep capability availability truthful: an unpublished provider cannot be advertised as available.
UPDATE industry_capabilities ic
SET delivery_status='planned'
WHERE ic.delivery_status='available'
  AND NOT EXISTS (
      SELECT 1
      FROM module_capabilities mc
      JOIN modules m ON m.id=mc.module_id
      WHERE mc.capability_id=ic.id
        AND mc.capability_mode IN ('provides','extends')
        AND m.status='published'
  );
