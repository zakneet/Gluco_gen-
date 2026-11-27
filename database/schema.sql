-- GlucoGen relational schema (MariaDB 10.4+ / MySQL 8+)
-- Executed by database/install.php. Uses CREATE TABLE IF NOT EXISTS so a re-run never wipes data.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('patient','doctor','admin') NOT NULL,
  first_name VARCHAR(80) NOT NULL,
  last_name VARCHAR(80) NOT NULL,
  phone VARCHAR(30) NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS doctors (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  specialty VARCHAR(120) NOT NULL DEFAULT 'Endocrinologie et diabétologie',
  license_number VARCHAR(40) NULL,
  bio TEXT NULL,
  UNIQUE KEY uq_doctors_user (user_id),
  CONSTRAINT fk_doctors_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS patients (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  code VARCHAR(20) NOT NULL,
  first_name VARCHAR(80) NOT NULL,
  last_name VARCHAR(80) NOT NULL,
  email VARCHAR(190) NULL,
  phone VARCHAR(30) NULL,
  birth_date DATE NULL,
  sex ENUM('F','M','autre') NULL,
  address VARCHAR(255) NULL,
  diabetes_context VARCHAR(255) NULL,
  is_synthetic TINYINT(1) NOT NULL DEFAULT 0,
  synthetic_scenario VARCHAR(80) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_patients_code (code),
  UNIQUE KEY uq_patients_user (user_id),
  KEY idx_patients_synth (is_synthetic),
  CONSTRAINT fk_patients_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One referring physician per patient: UNIQUE(patient_id) enforces it at database level.
CREATE TABLE IF NOT EXISTS doctor_patient_assignments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  doctor_id INT UNSIGNED NOT NULL,
  patient_id INT UNSIGNED NOT NULL,
  assigned_by INT UNSIGNED NULL,
  assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_assign_patient (patient_id),
  KEY idx_assign_doctor (doctor_id),
  CONSTRAINT fk_assign_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE,
  CONSTRAINT fk_assign_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_assign_by FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medical_records (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id INT UNSIGNED NOT NULL,
  doctor_id INT UNSIGNED NULL,
  record_type ENUM('antecedent','note','consultation','traitement_declare') NOT NULL DEFAULT 'note',
  title VARCHAR(190) NOT NULL,
  content TEXT NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_records_patient (patient_id, created_at),
  CONSTRAINT fk_records_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_records_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE SET NULL,
  CONSTRAINT fk_records_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medical_measurements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id INT UNSIGNED NOT NULL,
  measured_at DATETIME NOT NULL,
  glucose_mgdl DECIMAL(6,1) NULL,
  hba1c DECIMAL(4,1) NULL,
  weight_kg DECIMAL(5,1) NULL,
  height_cm DECIMAL(5,1) NULL,
  bmi DECIMAL(4,1) NULL,
  systolic SMALLINT UNSIGNED NULL,
  diastolic SMALLINT UNSIGNED NULL,
  source ENUM('patient','medecin','synthetique','appareil') NOT NULL DEFAULT 'patient',
  notes VARCHAR(500) NULL,
  submitted_by INT UNSIGNED NULL,
  review_status ENUM('non_verifie','verifie','a_controler') NOT NULL DEFAULT 'non_verifie',
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  review_note VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_meas_patient (patient_id, measured_at),
  CONSTRAINT fk_meas_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_meas_submitter FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_meas_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS genes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  symbol VARCHAR(20) NOT NULL,
  full_name VARCHAR(190) NOT NULL,
  ncbi_gene_id VARCHAR(20) NULL,
  chromosome VARCHAR(10) NULL,
  cytoband VARCHAR(20) NULL,
  description TEXT NULL,
  associated_traits TEXT NULL,
  data_source VARCHAR(190) NULL,
  source_url VARCHAR(255) NULL,
  UNIQUE KEY uq_genes_symbol (symbol)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS scientific_references (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  gene_id INT UNSIGNED NULL,
  title VARCHAR(400) NOT NULL,
  authors VARCHAR(255) NULL,
  journal VARCHAR(190) NULL,
  pub_year SMALLINT NULL,
  doi VARCHAR(120) NULL,
  url VARCHAR(255) NULL,
  summary TEXT NULL,
  verification ENUM('reference_publiee','base_de_donnees','espace_reserve_synthetique') NOT NULL DEFAULT 'reference_publiee',
  KEY idx_refs_gene (gene_id),
  CONSTRAINT fk_refs_gene FOREIGN KEY (gene_id) REFERENCES genes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS genetic_variants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  gene_id INT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL,
  rsid VARCHAR(20) NULL,
  label VARCHAR(190) NOT NULL,
  protein_change VARCHAR(40) NULL,
  ref_allele VARCHAR(10) NULL,
  alt_allele VARCHAR(10) NULL,
  variant_type VARCHAR(40) NOT NULL DEFAULT 'SNV',
  annotation TEXT NULL,
  feature_key VARCHAR(60) NULL,
  synthetic_position INT UNSIGNED NULL,
  source VARCHAR(190) NULL,
  is_synthetic TINYINT(1) NOT NULL DEFAULT 0,
  reference_id INT UNSIGNED NULL,
  UNIQUE KEY uq_variant_code (code),
  KEY idx_variant_gene (gene_id),
  CONSTRAINT fk_variant_gene FOREIGN KEY (gene_id) REFERENCES genes(id) ON DELETE CASCADE,
  CONSTRAINT fk_variant_ref FOREIGN KEY (reference_id) REFERENCES scientific_references(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reference_sequences (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  gene_id INT UNSIGNED NOT NULL,
  label VARCHAR(190) NOT NULL,
  sequence MEDIUMTEXT NOT NULL,
  seq_length INT UNSIGNED NOT NULL,
  is_synthetic TINYINT(1) NOT NULL DEFAULT 1,
  generator_seed INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_refseq_gene (gene_id),
  CONSTRAINT fk_refseq_gene FOREIGN KEY (gene_id) REFERENCES genes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS patient_sequences (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id INT UNSIGNED NOT NULL,
  gene_id INT UNSIGNED NULL,
  identifier VARCHAR(60) NOT NULL,
  label VARCHAR(190) NOT NULL,
  sequence MEDIUMTEXT NOT NULL,
  seq_length INT UNSIGNED NOT NULL,
  gc_content DECIMAL(5,2) NULL,
  origin ENUM('fasta','manuel','synthetique') NOT NULL,
  fasta_header VARCHAR(255) NULL,
  original_filename VARCHAR(190) NULL,
  stored_file VARCHAR(120) NULL,
  is_synthetic TINYINT(1) NOT NULL DEFAULT 0,
  notes VARCHAR(500) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_seq_identifier (identifier),
  KEY idx_seq_patient (patient_id),
  CONSTRAINT fk_seq_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_seq_gene FOREIGN KEY (gene_id) REFERENCES genes(id) ON DELETE SET NULL,
  CONSTRAINT fk_seq_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sequence_variants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sequence_id INT UNSIGNED NOT NULL,
  variant_id INT UNSIGNED NULL,
  position INT UNSIGNED NOT NULL,
  ref_nt VARCHAR(10) NOT NULL,
  alt_nt VARCHAR(10) NOT NULL,
  variant_type VARCHAR(40) NOT NULL DEFAULT 'SNV',
  zygosity ENUM('heterozygote','homozygote','non_determine') NOT NULL DEFAULT 'non_determine',
  annotation VARCHAR(500) NULL,
  source VARCHAR(120) NOT NULL DEFAULT 'Comparaison à la référence',
  is_synthetic TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_seqvar (sequence_id, position),
  KEY idx_seqvar_variant (variant_id),
  CONSTRAINT fk_seqvar_seq FOREIGN KEY (sequence_id) REFERENCES patient_sequences(id) ON DELETE CASCADE,
  CONSTRAINT fk_seqvar_variant FOREIGN KEY (variant_id) REFERENCES genetic_variants(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_models (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  version VARCHAR(40) NOT NULL,
  algorithm VARCHAR(120) NOT NULL,
  trained_at DATETIME NOT NULL,
  dataset_rows INT UNSIGNED NULL,
  dataset_seed INT NULL,
  metrics_json LONGTEXT NULL,
  features_json LONGTEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_model_version (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_analysis (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  analysis_uid VARCHAR(40) NOT NULL,
  patient_id INT UNSIGNED NOT NULL,
  model_id INT UNSIGNED NULL,
  requested_by INT UNSIGNED NULL,
  prediction_class VARCHAR(40) NOT NULL,
  prediction_label VARCHAR(190) NOT NULL,
  probability DECIMAL(5,4) NOT NULL,
  probabilities_json LONGTEXT NULL,
  input_features_json LONGTEXT NOT NULL,
  sequence_ids_json LONGTEXT NULL,
  limitations TEXT NULL,
  dataset_status VARCHAR(190) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_analysis_uid (analysis_uid),
  KEY idx_analysis_patient (patient_id, created_at),
  CONSTRAINT fk_analysis_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_analysis_model FOREIGN KEY (model_id) REFERENCES ai_models(id) ON DELETE SET NULL,
  CONSTRAINT fk_analysis_user FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_explanations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  analysis_id INT UNSIGNED NOT NULL,
  method ENUM('shap','importance_modele','permutation') NOT NULL,
  feature VARCHAR(60) NOT NULL,
  feature_value DECIMAL(10,3) NULL,
  contribution DECIMAL(10,5) NOT NULL,
  KEY idx_expl_analysis (analysis_id),
  CONSTRAINT fk_expl_analysis FOREIGN KEY (analysis_id) REFERENCES ai_analysis(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reports (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  analysis_id INT UNSIGNED NOT NULL,
  patient_id INT UNSIGNED NOT NULL,
  doctor_id INT UNSIGNED NULL,
  status ENUM('genere','en_revue','revise','rejete') NOT NULL DEFAULT 'genere',
  physician_notes TEXT NULL,
  interpretation TEXT NULL,
  patient_summary TEXT NULL,
  shared_with_patient TINYINT(1) NOT NULL DEFAULT 0,
  shared_at DATETIME NULL,
  reviewed_at DATETIME NULL,
  reanalysis_requested TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_report_analysis (analysis_id),
  KEY idx_report_doctor (doctor_id, status),
  CONSTRAINT fk_report_analysis FOREIGN KEY (analysis_id) REFERENCES ai_analysis(id) ON DELETE CASCADE,
  CONSTRAINT fk_report_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_report_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recommendations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id INT UNSIGNED NOT NULL,
  doctor_id INT UNSIGNED NULL,
  report_id INT UNSIGNED NULL,
  origin ENUM('ia','medecin') NOT NULL,
  category VARCHAR(60) NOT NULL,
  content TEXT NOT NULL,
  status ENUM('proposee','approuvee','rejetee','completee','archivee') NOT NULL DEFAULT 'proposee',
  is_shared TINYINT(1) NOT NULL DEFAULT 0,
  shared_at DATETIME NULL,
  notes VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_reco_patient (patient_id, status),
  CONSTRAINT fk_reco_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_reco_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE SET NULL,
  CONSTRAINT fk_reco_report FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS appointments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id INT UNSIGNED NOT NULL,
  doctor_id INT UNSIGNED NOT NULL,
  starts_at DATETIME NOT NULL,
  duration_min SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  appt_type ENUM('presentiel','en_ligne') NOT NULL DEFAULT 'presentiel',
  reason VARCHAR(500) NOT NULL,
  status ENUM('en_attente','confirme','annule','termine','reporte') NOT NULL DEFAULT 'en_attente',
  notes TEXT NULL,
  reschedule_request VARCHAR(500) NULL,
  is_follow_up TINYINT(1) NOT NULL DEFAULT 0,
  reminder_sent_at DATETIME NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_appt_doctor (doctor_id, starts_at),
  KEY idx_appt_patient (patient_id, starts_at),
  CONSTRAINT fk_appt_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_appt_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE,
  CONSTRAINT fk_appt_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS teleconsultations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  appointment_id INT UNSIGNED NOT NULL,
  provider ENUM('google_meet_manuel','google_calendar_api') NOT NULL DEFAULT 'google_meet_manuel',
  meet_url VARCHAR(255) NULL,
  calendar_event_id VARCHAR(190) NULL,
  summary TEXT NULL,
  completed_at DATETIME NULL,
  follow_up_appointment_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_tele_appt (appointment_id),
  CONSTRAINT fk_tele_appt FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
  CONSTRAINT fk_tele_follow FOREIGN KEY (follow_up_appointment_id) REFERENCES appointments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  category ENUM('rendez_vous','teleconsultation','rappel','rapport','recommandation','systeme','donnees') NOT NULL,
  title VARCHAR(190) NOT NULL,
  body VARCHAR(1000) NULL,
  link VARCHAR(255) NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_notif_user (user_id, is_read, created_at),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  to_email VARCHAR(190) NOT NULL,
  subject VARCHAR(255) NOT NULL,
  template VARCHAR(60) NOT NULL,
  status ENUM('envoye','echec','smtp_non_configure') NOT NULL,
  error_message VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_email_created (created_at),
  CONSTRAINT fk_email_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  event_type VARCHAR(60) NOT NULL,
  entity_type VARCHAR(60) NULL,
  entity_id INT UNSIGNED NULL,
  metadata LONGTEXT NULL,
  ip_address VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_log_created (created_at),
  KEY idx_log_user (user_id),
  KEY idx_log_event (event_type),
  CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dataset_runs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  seed INT NOT NULL,
  app_patients INT UNSIGNED NOT NULL,
  training_rows INT UNSIGNED NOT NULL,
  summary_json LONGTEXT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_runs_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
