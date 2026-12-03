-- site/0002_vehicles_image.sql — each vehicle's photo file, uploaded in the admin.
-- Photos live in public/uploads/vehicles/700/<image> (and the full size in .../original/).
-- Until now the photo was found from the slug (<slug>.avif), so existing vehicles keep that file.

ALTER TABLE vehicles ADD COLUMN image VARCHAR(191) NULL;

UPDATE vehicles SET image = CONCAT(slug, '.avif') WHERE image IS NULL;
