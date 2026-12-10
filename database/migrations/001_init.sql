CREATE DATABASE IF NOT EXISTS instrument_sound_finder
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE instrument_sound_finder;

-- 1. Kho mẫu âm thanh
CREATE TABLE IF NOT EXISTS audio_samples (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sample_code VARCHAR(120) NOT NULL UNIQUE,
    instrument_family VARCHAR(50) NOT NULL,
    instrument_code VARCHAR(100) NOT NULL,
    pitch INT NOT NULL,
    source_name VARCHAR(150) NOT NULL DEFAULT 'NSynth',
    usage_license VARCHAR(150) NOT NULL DEFAULT 'CC BY 4.0 - Google Magenta NSynth',
    file_path VARCHAR(255) NOT NULL,
    public_url VARCHAR(255) NOT NULL,
    status ENUM('published', 'unpublished') NOT NULL DEFAULT 'published',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_family_pitch (instrument_family, pitch),
    INDEX idx_status (status)
) ENGINE=InnoDB;

-- 2. Lịch sử truy vấn nhận dạng (dùng query_token tránh tạo trùng khi bấm thử lại)
CREATE TABLE IF NOT EXISTS analysis_queries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    query_token VARCHAR(64) NOT NULL UNIQUE,
    original_filename VARCHAR(255) NOT NULL,
    stored_path VARCHAR(255) NOT NULL,
    predicted_family VARCHAR(50) NULL,
    confidence DECIMAL(6,4) NULL,
    result_json LONGTEXT NULL,
    status ENUM('pending', 'completed', 'failed') NOT NULL DEFAULT 'pending',
    error_code VARCHAR(60) NULL,
    error_message TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 3. Phản hồi khi kết quả nhận dạng chưa phù hợp
CREATE TABLE IF NOT EXISTS search_feedbacks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    query_id INT NOT NULL,
    selected_sample_id INT NULL,
    expected_family VARCHAR(50) NULL,
    comment TEXT NULL,
    is_resolved TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_feedback_query FOREIGN KEY (query_id) REFERENCES analysis_queries(id) ON DELETE CASCADE,
    CONSTRAINT fk_feedback_sample FOREIGN KEY (selected_sample_id) REFERENCES audio_samples(id) ON DELETE SET NULL
) ENGINE=InnoDB;