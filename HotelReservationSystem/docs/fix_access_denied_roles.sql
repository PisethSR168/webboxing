/* Run once in phpMyAdmin if older accounts use Customer / Guest / Administrator.
   The PHP update also accepts these aliases at login. */
UPDATE users
SET role = CASE LOWER(TRIM(role))
    WHEN 'customer' THEN 'user'
    WHEN 'guest' THEN 'user'
    WHEN 'client' THEN 'user'
    WHEN 'administrator' THEN 'admin'
    ELSE LOWER(TRIM(role))
END;

/* Staff and managers must be active and assigned to the correct hotel. */
SELECT id, name, email, role, hotel_id, status
FROM users
ORDER BY role, id;
