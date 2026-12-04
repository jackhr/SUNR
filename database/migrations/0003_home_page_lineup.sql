-- The home page lineup (vehicles.landing_order) is now managed by the admin as 1, 2, 3… with no gaps or
-- duplicates, and only bookable vehicles can be in it. Bring existing data in line once: take hidden vehicles
-- off, then renumber the rest in their current order (ties broken by id). Data only; no schema change.

UPDATE vehicles SET landing_order = NULL WHERE showing = 0 AND landing_order IS NOT NULL;

UPDATE vehicles v
  JOIN (SELECT id, ROW_NUMBER() OVER (ORDER BY landing_order, id) AS n
          FROM vehicles WHERE landing_order IS NOT NULL) r ON r.id = v.id
   SET v.landing_order = r.n;
