-- Phase 4.3: retry-safe public restaurant/cafe order placement.
-- NULL keys preserve legacy/admin-created orders; keyed requests are unique per tenant and SaaS product.
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='orders' AND column_name='idempotency_key')=0,'ALTER TABLE orders ADD COLUMN idempotency_key VARCHAR(128) NULL AFTER saas_product_id','SELECT 1');
PREPARE phase43_stmt FROM @ddl; EXECUTE phase43_stmt; DEALLOCATE PREPARE phase43_stmt;
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='orders' AND column_name='request_hash')=0,'ALTER TABLE orders ADD COLUMN request_hash CHAR(64) NULL AFTER idempotency_key','SELECT 1');
PREPARE phase43_stmt FROM @ddl; EXECUTE phase43_stmt; DEALLOCATE PREPARE phase43_stmt;
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='orders' AND index_name='uq_orders_product_idempotency')=0,'CREATE UNIQUE INDEX uq_orders_product_idempotency ON orders(tenant_id,saas_product_id,idempotency_key)','SELECT 1');
PREPARE phase43_stmt FROM @ddl; EXECUTE phase43_stmt; DEALLOCATE PREPARE phase43_stmt;
