-- Phase 4.3: explicit SaaS product ownership for menus and their orders.
-- Existing rows stay NULL: no tenant/product association is guessed or backfilled.
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='menus' AND column_name='saas_product_id')=0,'ALTER TABLE menus ADD COLUMN saas_product_id INT UNSIGNED NULL AFTER tenant_id','SELECT 1');
PREPARE phase43_stmt FROM @ddl; EXECUTE phase43_stmt; DEALLOCATE PREPARE phase43_stmt;
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='menus' AND index_name='idx_menus_saas_product')=0,'CREATE INDEX idx_menus_saas_product ON menus(tenant_id,saas_product_id,is_default)','SELECT 1');
PREPARE phase43_stmt FROM @ddl; EXECUTE phase43_stmt; DEALLOCATE PREPARE phase43_stmt;
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='menus' AND constraint_name='fk_menus_saas_product')=0,'ALTER TABLE menus ADD CONSTRAINT fk_menus_saas_product FOREIGN KEY(saas_product_id) REFERENCES saas_products(id) ON DELETE RESTRICT','SELECT 1');
PREPARE phase43_stmt FROM @ddl; EXECUTE phase43_stmt; DEALLOCATE PREPARE phase43_stmt;
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='orders' AND column_name='saas_product_id')=0,'ALTER TABLE orders ADD COLUMN saas_product_id INT UNSIGNED NULL AFTER tenant_id','SELECT 1');
PREPARE phase43_stmt FROM @ddl; EXECUTE phase43_stmt; DEALLOCATE PREPARE phase43_stmt;
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='orders' AND index_name='idx_orders_saas_product')=0,'CREATE INDEX idx_orders_saas_product ON orders(tenant_id,saas_product_id,status,placed_at)','SELECT 1');
PREPARE phase43_stmt FROM @ddl; EXECUTE phase43_stmt; DEALLOCATE PREPARE phase43_stmt;
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='orders' AND constraint_name='fk_orders_saas_product')=0,'ALTER TABLE orders ADD CONSTRAINT fk_orders_saas_product FOREIGN KEY(saas_product_id) REFERENCES saas_products(id) ON DELETE RESTRICT','SELECT 1');
PREPARE phase43_stmt FROM @ddl; EXECUTE phase43_stmt; DEALLOCATE PREPARE phase43_stmt;
