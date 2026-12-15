-- JSR · initial schema · MySQL 8 / MariaDB 10.6+ · utf8mb4
-- Applied by the installer (php bin/jsr.php migrate, or /install on the web).
-- Changes after this file go in new numbered files (002_..., 003_...), never by editing this one.

CREATE TABLE users (               -- editors and admins only; authors need no account in v1
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,   -- password_hash() in PHP
  role ENUM('section_editor','editor_in_chief','admin') NOT NULL DEFAULT 'section_editor',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categories (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(40) NOT NULL UNIQUE,
  name_ar VARCHAR(120) NOT NULL,
  name_en VARCHAR(120) NOT NULL,
  editor_id INT UNSIGNED NULL,               -- a section opens for submissions only when it has an editor
  needs_chief_approval TINYINT(1) NOT NULL DEFAULT 0, -- 1 for medical / health fields
  sort_order SMALLINT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (editor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE papers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ref_code VARCHAR(20) NULL UNIQUE,            -- JSR-2026-0001, set on submit
  track ENUM('rejected','idea') NOT NULL DEFAULT 'rejected',  -- previously rejected / unreviewed idea never submitted
  why_publish TEXT NOT NULL,                   -- both tracks; shown first to the editor
  title_ar VARCHAR(300) NOT NULL,
  title_en VARCHAR(300) NOT NULL,              -- both required
  category_id SMALLINT UNSIGNED NOT NULL,
  language ENUM('ar','en','other') NOT NULL DEFAULT 'ar',
  abstract_ar TEXT NOT NULL,
  abstract_en TEXT NOT NULL,                   -- both required; other author text stays in the paper language
  file_path VARCHAR(255) NULL,                 -- relative to storage/uploads, outside the web root
  keywords VARCHAR(300) NOT NULL,
  research_type ENUM('experimental','observational','review','theoretical','case','other') NOT NULL,
  proof_path VARCHAR(255) NULL,                -- rejection letter, editor only; required when track='rejected'
  reviews_path VARCHAR(255) NULL,              -- reviewer reports, published only with permission
  ai_level ENUM('none','assist','partial','full') NOT NULL,
  ai_tools VARCHAR(300) NULL,                  -- required when ai_level <> 'none'
  ai_logs_kept TINYINT(1) NOT NULL DEFAULT 0,
  -- track = 'rejected' (required by the app when track='rejected')
  venue_type ENUM('journal','conference','thesis','funding','preprint','other') NULL,
  venue_name VARCHAR(200) NULL,
  hide_venue TINYINT(1) NOT NULL DEFAULT 0,
  rejected_on DATE NULL,
  rejection_stage ENUM('desk','review','revision') NULL,
  rejection_summary TEXT NULL,                 -- 100-500 words, published
  -- track = 'idea' (required by the app when track='idea')
  idea_sentence VARCHAR(200) NULL,             -- one-sentence summary shown under the title
  core_idea TEXT NULL,
  expected_rejection TEXT NULL,
  limitations TEXT NULL,
  test_plan TEXT NULL,
  lessons TEXT NULL,                           -- optional
  human_subjects TINYINT(1) NOT NULL,
  ethics_ref VARCHAR(120) NULL,
  coi VARCHAR(300) NOT NULL,
  data_url VARCHAR(255) NULL,
  license ENUM('CC BY 4.0','CC BY-NC 4.0') NOT NULL DEFAULT 'CC BY 4.0',
  show_author TINYINT(1) NOT NULL DEFAULT 1,   -- 0 = publish without the author's name
  signature VARCHAR(120) NOT NULL,
  extra_notice ENUM('none','medical','financial','legal') NOT NULL DEFAULT 'none',
  status ENUM('incomplete','pending','escalated','approved','revision','rejected','removed') NOT NULL DEFAULT 'pending',
  editor_id INT UNSIGNED NULL,
  editor_note TEXT NULL,
  submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at DATETIME NULL,
  published_at DATETIME NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  views INT UNSIGNED NOT NULL DEFAULT 0,
  submitter_ip VARBINARY(16) NULL,             -- inet_pton(); for abuse handling only
  FOREIGN KEY (category_id) REFERENCES categories(id),
  FOREIGN KEY (editor_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_status_pub (status, published_at),
  INDEX idx_track_status (track, status),
  INDEX idx_lang_status (language, status),
  INDEX idx_cat_status (category_id, status),
  FULLTEXT ft_text (title_ar, title_en, abstract_ar, abstract_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE authors (             -- corresponding author + co-authors
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  paper_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  affiliation VARCHAR(200) NULL,
  email VARCHAR(190) NOT NULL,                 -- never shown publicly
  orcid CHAR(19) NULL,
  role VARCHAR(120) NULL,
  is_corresponding TINYINT(1) NOT NULL DEFAULT 0,
  consent_token CHAR(64) NULL,                 -- co-author confirmation link (hex of 32 random bytes)
  consented_at DATETIME NULL,
  sort_order TINYINT NOT NULL DEFAULT 0,
  FOREIGN KEY (paper_id) REFERENCES papers(id) ON DELETE CASCADE,
  INDEX idx_email (email)                      -- idea track: 1 submission per author per month
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rejection_reasons (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,            -- method, design, stats, ethics, novel, scope, write, claims, other
  label_ar VARCHAR(150) NOT NULL,
  label_en VARCHAR(150) NOT NULL,
  sort_order SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE paper_reasons (
  paper_id INT UNSIGNED NOT NULL,
  reason_id SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (paper_id, reason_id),
  FOREIGN KEY (paper_id) REFERENCES papers(id) ON DELETE CASCADE,
  FOREIGN KEY (reason_id) REFERENCES rejection_reasons(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE declarations (        -- versioned legal text; never edit a used row, add a new version
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL,
  version SMALLINT NOT NULL DEFAULT 1,
  text_ar TEXT NOT NULL,
  text_en TEXT NOT NULL,
  track ENUM('all','rejected','idea') NOT NULL DEFAULT 'all',
  is_required TINYINT(1) NOT NULL DEFAULT 1,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order SMALLINT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_code_version (code, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE paper_declarations (  -- proof of exactly which text the author accepted
  paper_id INT UNSIGNED NOT NULL,
  declaration_id SMALLINT UNSIGNED NOT NULL,
  accepted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (paper_id, declaration_id),
  FOREIGN KEY (paper_id) REFERENCES papers(id) ON DELETE CASCADE,
  FOREIGN KEY (declaration_id) REFERENCES declarations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE editorial_log (       -- audit trail of every decision
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  paper_id INT UNSIGNED NOT NULL,
  editor_id INT UNSIGNED NOT NULL,
  action ENUM('approved','revision','escalated','rejected','removed','restored') NOT NULL,
  checklist JSON NULL,
  note TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (paper_id) REFERENCES papers(id),
  FOREIGN KEY (editor_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reports (             -- reader takedown / abuse reports
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  paper_id INT UNSIGNED NOT NULL,
  reason ENUM('copyright','personal_data','harmful','defamation','other') NOT NULL,
  details TEXT NULL,
  reporter_email VARCHAR(190) NULL,
  status ENUM('open','resolved','dismissed') NOT NULL DEFAULT 'open',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (paper_id) REFERENCES papers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ad_slots (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,  -- header_leaderboard, sidebar_box, in_feed, in_article, footer_banner
  size VARCHAR(20) NULL,
  ad_code TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
