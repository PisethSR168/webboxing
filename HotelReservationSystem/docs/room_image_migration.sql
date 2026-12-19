USE hotel_management_db;

ALTER TABLE rooms
    ADD COLUMN IF NOT EXISTS image VARCHAR(255) NULL AFTER description;

-- Example: store only the uploaded filename.
-- UPDATE rooms SET image = 'room_101.webp' WHERE id = 1;
