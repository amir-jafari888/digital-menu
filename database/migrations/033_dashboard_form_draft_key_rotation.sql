-- Add key identifiers so multiple encryption keys can coexist during rotation.
ALTER TABLE dashboard_form_drafts
  ADD COLUMN key_id VARCHAR(32) NOT NULL DEFAULT 'legacy' AFTER schema_version;
