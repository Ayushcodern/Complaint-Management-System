-- 002_assign_existing.sql
-- One-time: give every UNASSIGNED open (Pending / In Progress) complaint to the
-- admin of its category. Closed complaints and categories with no admin are
-- left alone. Safe to run twice (it only touches rows still unassigned).
UPDATE complaints c
SET c.assigned_admin_id = (
    SELECT MIN(a.admin_id) FROM admins a
    WHERE a.role = 'category_admin' AND a.category_id = c.category_id
)
WHERE c.assigned_admin_id IS NULL
  AND c.status_id IN (1, 2);
