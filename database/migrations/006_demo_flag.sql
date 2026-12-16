-- Demo flag: the fictional example papers stay on the site (they show how the journal works) but carry
-- a "Fictional example" stamp, are noindex and stay out of sitemap.xml.

ALTER TABLE papers ADD COLUMN is_demo TINYINT(1) NOT NULL DEFAULT 0 AFTER status;

-- Mark demo rows already loaded by `php bin/jsr.php demo` (database/demo/demo_papers.sql).
-- Two conditions must both hold, so a real paper can never be caught:
--   1. ref_code is one of the seven demo codes JSR-2026-0001 .. JSR-2026-0007. On their own these codes
--      are not enough: a live site without demo data hands out the same codes to real submissions.
--   2. the corresponding author's email ends in '@example.invalid'. The .invalid top-level domain is
--      reserved (RFC 2606) and can never receive mail, so no real submitter can have such an address;
--      every demo paper uses demoN@example.invalid.
-- On a fresh install this matches nothing (migrations run before the demo is loaded); demo_papers.sql
-- then sets is_demo = 1 itself.
UPDATE papers p
SET p.is_demo = 1
WHERE p.ref_code IN ('JSR-2026-0001','JSR-2026-0002','JSR-2026-0003','JSR-2026-0004','JSR-2026-0005','JSR-2026-0006','JSR-2026-0007')
  AND EXISTS (SELECT 1 FROM authors a
              WHERE a.paper_id = p.id AND a.is_corresponding = 1 AND a.email LIKE '%@example.invalid');
