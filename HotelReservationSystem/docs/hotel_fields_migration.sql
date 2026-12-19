USE hotel_management_db;

ALTER TABLE hotels
    ADD COLUMN IF NOT EXISTS city VARCHAR(100) NULL AFTER name,
    ADD COLUMN IF NOT EXISTS address VARCHAR(255) NULL AFTER city,
    ADD COLUMN IF NOT EXISTS description TEXT NULL AFTER address,
    ADD COLUMN IF NOT EXISTS phone VARCHAR(30) NULL AFTER description,
    ADD COLUMN IF NOT EXISTS email VARCHAR(150) NULL AFTER phone,
    ADD COLUMN IF NOT EXISTS website VARCHAR(255) NULL AFTER email,
    ADD COLUMN IF NOT EXISTS rating DECIMAL(2,1) NOT NULL DEFAULT 5.0 AFTER website,
    ADD COLUMN IF NOT EXISTS image VARCHAR(255) NULL AFTER rating,
    ADD COLUMN IF NOT EXISTS status ENUM('active','inactive') NOT NULL DEFAULT 'active' AFTER image,
    ADD COLUMN IF NOT EXISTS created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER status;

-- If an older database has hotels.location, run this statement manually:
-- UPDATE hotels SET address = location
-- WHERE (address IS NULL OR address = '') AND location IS NOT NULL AND location <> '';

ALTER TABLE rooms
    ADD COLUMN IF NOT EXISTS image VARCHAR(255) NULL AFTER description;
