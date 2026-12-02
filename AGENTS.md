# Project Development Rules

## Database Source of Truth

- `database.sql` is the single authoritative, complete reference for the project's database schema and its canonical demo/seed data.
- Every database change must be reflected in `database.sql` in the same change set. This includes creating, altering, or removing tables, columns, indexes, constraints, foreign keys, enums, and database-level objects, as well as intentional changes to canonical seed data.
- Never make a database change only in a local, development, staging, or production database. The repository file must remain the source of truth.
- Before editing the database, fetch the latest `database.sql` from the repository and use its current blob SHA when updating it. Never overwrite using a stale copy.
- Keep the SQL definition complete and internally consistent: preserve dependency order, indexes, constraints, character set, collation, and relevant database conventions.
- Review the impact on existing application code, models, services, API endpoints, tenant isolation, and backward compatibility whenever the schema changes.
- Do not execute `database.sql` against a database containing real data as a routine update. The current file drops and recreates tables; importing it can destroy existing data. Any deployment/update procedure must protect existing data and use a reviewed, non-destructive migration or backup-and-restore plan where appropriate.
- After each database change, verify the resulting schema definition and update the relevant documentation if setup or deployment instructions change.
- Do not claim a database change has been applied to a live database unless that operation was actually performed and verified.

## General Change Discipline

- Inspect the current repository implementation before proposing or making changes.
- Prefer incremental, backward-compatible changes over unnecessary rewrites.
- Keep tenant data isolation enforced in backend queries and authorization; hiding UI elements is not an access-control mechanism.
