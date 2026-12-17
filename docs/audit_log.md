# Audit history

GET /admin/audit-logs returns items, total, page and limit, newest first. Filter by actor (exact email or ID), action, entityType, entityId and inclusive UTC dates from/to (YYYY-MM-DD). Admins and finance staff only.

Each row snapshots actor ID, email and roles, action, target, IP, UTC epoch seconds and changes.before / changes.after. Doctrine writes changed, allowlisted fields inside the admin transaction. Free text, credentials, request bodies and signed tracking links are excluded or masked. Only committed mutations appear. Database triggers reject updates and deletes. Restrict database DDL privileges and protect backups since staff identifiers and IPs are personal data.

Trusted console role commands and super-admin provisioning use a system actor snapshot (ID 0, console@localhost, empty roles, no IP). Retain host access logs for individual console attribution. The database migration needs TRIGGER permission. Restore using the same database service account or remap trigger definers.
