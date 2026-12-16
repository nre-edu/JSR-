-- Email confirmation of the corresponding author. A submission stays 'incomplete' (invisible to editors)
-- until the link sent to the author's email is used. Only a SHA-256 of the link token is stored.
ALTER TABLE papers ADD COLUMN confirm_hash CHAR(64) NULL AFTER submitter_ip;
ALTER TABLE papers ADD COLUMN confirmed_at DATETIME NULL AFTER confirm_hash;
ALTER TABLE papers ADD UNIQUE INDEX uq_confirm_hash (confirm_hash);
-- Everything submitted before this change counts as confirmed.
UPDATE papers SET confirmed_at = submitted_at WHERE status <> 'incomplete' AND confirmed_at IS NULL;
