-- Phase 3: rate-limit reader reports by IP (abuse handling only).
ALTER TABLE reports ADD COLUMN reporter_ip VARBINARY(16) NULL AFTER reporter_email;
ALTER TABLE reports ADD INDEX idx_ip_created (reporter_ip, created_at);
ALTER TABLE papers ADD INDEX idx_ip_submitted (submitter_ip, submitted_at);
-- Reference numbers come from a counter row per year (avoids gap-lock deadlocks on the first paper of a year).
CREATE TABLE IF NOT EXISTS ref_counters (
  year SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
  n INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- User decision 2026-12-15: editor_note stays public for readers; a separate internal note is for editors only.
ALTER TABLE papers ADD COLUMN editor_internal_note TEXT NULL AFTER editor_note;
