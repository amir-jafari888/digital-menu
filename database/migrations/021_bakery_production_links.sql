-- Phase 4.2.1: explicit recipe/batch association for bakery custom orders.
ALTER TABLE industry_record_links
  ADD COLUMN production_recipe_id BIGINT UNSIGNED NULL AFTER booking_id,
  ADD COLUMN production_batch_id BIGINT UNSIGNED NULL AFTER production_recipe_id,
  ADD UNIQUE KEY uq_industry_record_production_batch (production_batch_id),
  ADD KEY idx_industry_record_production_recipe (tenant_id,product_id,branch_id,production_recipe_id),
  ADD CONSTRAINT fk_industry_record_production_recipe FOREIGN KEY (production_recipe_id) REFERENCES inventory_production_recipes(id) ON DELETE RESTRICT,
  ADD CONSTRAINT fk_industry_record_production_batch FOREIGN KEY (production_batch_id) REFERENCES inventory_production_batches(id) ON DELETE RESTRICT;
