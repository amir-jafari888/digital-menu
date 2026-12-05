-- Dashboard Activity Stream: indexed product/branch scope for legacy audit events.
-- Missing scope metadata remains NULL and is deliberately excluded from tenant feeds.
ALTER TABLE audit_events
  ADD COLUMN product_id INT UNSIGNED
    GENERATED ALWAYS AS (CAST(JSON_UNQUOTE(JSON_EXTRACT(payload_json, '$.product_id')) AS UNSIGNED)) STORED,
  ADD COLUMN branch_id INT UNSIGNED
    GENERATED ALWAYS AS (CAST(JSON_UNQUOTE(JSON_EXTRACT(payload_json, '$.branch_id')) AS UNSIGNED)) STORED;

ALTER TABLE audit_events
  ADD KEY idx_audit_events_dashboard_scope (tenant_id, product_id, branch_id, created_at, id);

ALTER TABLE domain_event_outbox
  ADD KEY idx_domain_event_activity_scope (tenant_id, product_id, branch_id, created_at, id);
