UPDATE users u
JOIN (
    SELECT COUNT(*) AS total
    FROM users
    WHERE can_appoint_super_admin = 1
) c
SET u.role = 'super_admin',
    u.can_appoint_super_admin = 1
WHERE u.phone = '+628yyyyyyyyyy'
  AND u.status = 'approved'
  AND c.total < 2;
