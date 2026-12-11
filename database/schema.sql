-- JSR · MySQL 8 / MariaDB · utf8mb4
CREATE TABLE categories (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(40) NOT NULL UNIQUE,
  name_ar VARCHAR(120) NOT NULL, name_en VARCHAR(120),
  editor_id INT UNSIGNED NULL,               -- a section opens only when it has an editor
  needs_chief_approval TINYINT(1) DEFAULT 0, -- 1 for medical / health / psychology
  sort_order SMALLINT DEFAULT 0, is_active TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (               -- editors and admins only; authors need no account in v1
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,   -- password_hash() in PHP
  role ENUM('section_editor','editor_in_chief','admin') NOT NULL DEFAULT 'section_editor',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE papers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ref_code VARCHAR(20) UNIQUE,                 -- JSR-2026-0001, set on submit
  track ENUM('rejected','idea') NOT NULL DEFAULT 'rejected',  -- previously rejected / unreviewed idea never submitted
  why_publish TEXT NOT NULL,                   -- both tracks; shown first to the editor
  title_ar VARCHAR(300) NOT NULL, title_en VARCHAR(300) NOT NULL,   -- both required
  category_id SMALLINT UNSIGNED NOT NULL,
  language ENUM('ar','en','other') DEFAULT 'ar',
  abstract_ar TEXT NOT NULL, abstract_en TEXT NOT NULL,             -- both required; other author text stays in the paper language
  file_path VARCHAR(255),                      -- stored outside public_html
  keywords VARCHAR(300) NOT NULL,
  research_type ENUM('experimental','observational','review','theoretical','case','other') NOT NULL,
  proof_path VARCHAR(255),                     -- rejection letter, editor only; required when track='rejected'
  reviews_path VARCHAR(255),                   -- reviewer reports, publish only with permission
  ai_level ENUM('none','assist','partial','full') NOT NULL,   -- any rejected paper, AI or not
  ai_tools VARCHAR(300),                       -- required when ai_level <> 'none'
  ai_logs_kept TINYINT(1) DEFAULT 0,
  -- track = 'rejected' (required by app when track='rejected')
  venue_type ENUM('journal','conference','thesis','funding','preprint','other') NULL,
  venue_name VARCHAR(200) NULL, hide_venue TINYINT(1) DEFAULT 0,
  rejected_on DATE NULL,
  rejection_stage ENUM('desk','review','revision') NULL,
  rejection_summary TEXT NULL,                 -- 100-500 words, published
  -- track = 'idea' (required by app when track='idea')
  idea_sentence VARCHAR(200) NULL,             -- one-sentence summary shown under the title
  core_idea TEXT NULL, expected_rejection TEXT NULL,
  limitations TEXT NULL, test_plan TEXT NULL,
  lessons TEXT,                                -- optional
  human_subjects TINYINT(1) NOT NULL, ethics_ref VARCHAR(120),
  coi VARCHAR(300) NOT NULL, data_url VARCHAR(255),
  license ENUM('CC BY 4.0','CC BY-NC 4.0') DEFAULT 'CC BY 4.0',
  signature VARCHAR(120) NOT NULL,
  extra_notice ENUM('none','medical','financial','legal') DEFAULT 'none',
  status ENUM('incomplete','pending','escalated','approved','revision','rejected','removed') NOT NULL DEFAULT 'pending',
  editor_id INT UNSIGNED NULL, editor_note TEXT,
  submitted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  reviewed_at DATETIME NULL, published_at DATETIME NULL,
  views INT UNSIGNED DEFAULT 0,
  submitter_ip VARBINARY(16),
  FOREIGN KEY (category_id) REFERENCES categories(id),
  FOREIGN KEY (editor_id) REFERENCES users(id),
  INDEX (status, published_at), INDEX (track, status), INDEX (language, status), INDEX (track, submitted_at),  -- idea track: 1 submission / author / month (checked in PHP via authors.email)
  FULLTEXT (title_ar, title_en, abstract_ar, abstract_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE authors (             -- corresponding author + co-authors
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  paper_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL, affiliation VARCHAR(200),
  email VARCHAR(190) NOT NULL,                 -- never shown publicly
  orcid CHAR(19), role VARCHAR(120),
  is_corresponding TINYINT(1) DEFAULT 0,
  consent_token CHAR(32), consented_at DATETIME NULL,  -- co-author confirmation email
  sort_order TINYINT DEFAULT 0,
  FOREIGN KEY (paper_id) REFERENCES papers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE rejection_reasons (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,            -- method, design, stats, ethics, novel, scope, write, claims, other
  label_ar VARCHAR(150) NOT NULL, label_en VARCHAR(150)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE paper_reasons (
  paper_id INT UNSIGNED, reason_id SMALLINT UNSIGNED,
  PRIMARY KEY (paper_id, reason_id),
  FOREIGN KEY (paper_id) REFERENCES papers(id) ON DELETE CASCADE,
  FOREIGN KEY (reason_id) REFERENCES rejection_reasons(id)
) ENGINE=InnoDB;

CREATE TABLE declarations (        -- versioned legal text
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL, version SMALLINT NOT NULL DEFAULT 1,
  text_ar TEXT NOT NULL, text_en TEXT,
  track ENUM('all','rejected','idea') NOT NULL DEFAULT 'all',
  is_required TINYINT(1) DEFAULT 1, is_active TINYINT(1) DEFAULT 1,
  UNIQUE (code, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE paper_declarations (  -- proof of what the author accepted
  paper_id INT UNSIGNED, declaration_id SMALLINT UNSIGNED,
  accepted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (paper_id, declaration_id),
  FOREIGN KEY (paper_id) REFERENCES papers(id) ON DELETE CASCADE,
  FOREIGN KEY (declaration_id) REFERENCES declarations(id)
) ENGINE=InnoDB;

CREATE TABLE editorial_log (       -- audit trail of every decision
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  paper_id INT UNSIGNED NOT NULL, editor_id INT UNSIGNED NOT NULL,
  action ENUM('approved','revision','escalated','rejected','removed','restored') NOT NULL,
  checklist JSON, note TEXT,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (paper_id) REFERENCES papers(id), FOREIGN KEY (editor_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE reports (             -- reader takedown / abuse reports
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  paper_id INT UNSIGNED NOT NULL,
  reason ENUM('copyright','personal_data','harmful','defamation','other') NOT NULL,
  details TEXT, reporter_email VARCHAR(190),
  status ENUM('open','resolved','dismissed') DEFAULT 'open',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (paper_id) REFERENCES papers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ad_slots (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,  -- header_leaderboard, sidebar_box, in_feed, in_article, footer_banner
  size VARCHAR(20), ad_code TEXT, is_active TINYINT(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
