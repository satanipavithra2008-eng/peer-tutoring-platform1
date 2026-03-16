-- ========================================
-- PeerTutor Database Schema
-- Version: 1.0.0
-- ========================================

-- Drop database if exists (for fresh installation)
DROP DATABASE IF EXISTS peertutor_db;

-- Create database
CREATE DATABASE peertutor_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

-- Use database
USE peertutor_db;

-- ========================================
-- Users and Authentication Tables
-- ========================================

-- Users table
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    bio TEXT,
    avatar VARCHAR(255),
    role ENUM('student', 'tutor', 'admin') DEFAULT 'student',
    is_verified BOOLEAN DEFAULT FALSE,
    email_verified BOOLEAN DEFAULT FALSE,
    email_verification_token VARCHAR(255),
    password_reset_token VARCHAR(255),
    password_reset_expires DATETIME,
    last_login DATETIME,
    last_active DATETIME,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_email (email),
    INDEX idx_username (username),
    INDEX idx_role (role),
    INDEX idx_verified (is_verified),
    FULLTEXT INDEX idx_search (username, full_name, email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- User tokens for remember me functionality
CREATE TABLE user_tokens (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    token VARCHAR(255) NOT NULL,
    device_name VARCHAR(255),
    device_ip VARCHAR(45),
    user_agent TEXT,
    last_used DATETIME,
    expiry DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_token (token),
    INDEX idx_expiry (expiry),
    INDEX idx_user_device (user_id, device_ip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Login logs for security
CREATE TABLE login_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    login_time DATETIME NOT NULL,
    ip_address VARCHAR(45),
    user_agent TEXT,
    device_type ENUM('desktop', 'mobile', 'tablet', 'unknown') DEFAULT 'unknown',
    browser VARCHAR(50),
    os VARCHAR(50),
    location VARCHAR(255),
    status ENUM('success', 'failed') DEFAULT 'success',
    failure_reason VARCHAR(255),
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_login (user_id, login_time),
    INDEX idx_ip (ip_address),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- Tutor Profile Tables
-- ========================================

-- Tutor profiles
CREATE TABLE tutor_profiles (
    user_id INT PRIMARY KEY,
    hourly_rate DECIMAL(10,2) DEFAULT 0.00,
    rating DECIMAL(3,2) DEFAULT 0.00,
    total_reviews INT DEFAULT 0,
    total_sessions INT DEFAULT 0,
    total_students INT DEFAULT 0,
    education TEXT,
    experience TEXT,
    certifications TEXT,
    languages JSON,
    featured BOOLEAN DEFAULT FALSE,
    verification_status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    verification_documents TEXT,
    response_time INT DEFAULT 0, -- in minutes
    accepting_students BOOLEAN DEFAULT TRUE,
    teaching_approach TEXT,
    achievements TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_rating (rating),
    INDEX idx_featured (featured),
    INDEX idx_verification (verification_status),
    INDEX idx_hourly_rate (hourly_rate)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Subjects table
CREATE TABLE subjects (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) UNIQUE NOT NULL,
    category VARCHAR(50),
    description TEXT,
    icon VARCHAR(50),
    popularity INT DEFAULT 0,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX idx_category (category),
    INDEX idx_popularity (popularity),
    INDEX idx_slug (slug),
    FULLTEXT INDEX idx_search (name, description)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tutor subjects (many-to-many)
CREATE TABLE tutor_subjects (
    tutor_id INT NOT NULL,
    subject_id INT NOT NULL,
    proficiency_level ENUM('beginner', 'intermediate', 'advanced', 'expert') DEFAULT 'intermediate',
    experience_years INT DEFAULT 0,
    hourly_rate_modifier DECIMAL(10,2) DEFAULT 0.00,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    PRIMARY KEY (tutor_id, subject_id),
    FOREIGN KEY (tutor_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    INDEX idx_proficiency (proficiency_level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tutor availability
CREATE TABLE tutor_availability (
    id INT PRIMARY KEY AUTO_INCREMENT,
    tutor_id INT NOT NULL,
    day_of_week ENUM('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday') NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    is_recurring BOOLEAN DEFAULT TRUE,
    specific_date DATE,
    timezone VARCHAR(50) DEFAULT 'UTC',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (tutor_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_tutor_day (tutor_id, day_of_week),
    INDEX idx_date (specific_date),
    CHECK (start_time < end_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tutor unavailable dates (vacation, holidays, etc.)
CREATE TABLE tutor_unavailable (
    id INT PRIMARY KEY AUTO_INCREMENT,
    tutor_id INT NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    reason VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (tutor_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_tutor_dates (tutor_id, start_date, end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- Session Management Tables
-- ========================================

-- Tutoring sessions
CREATE TABLE sessions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    student_id INT NOT NULL,
    tutor_id INT NOT NULL,
    subject_id INT NOT NULL,
    session_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    duration INT NOT NULL, -- in minutes
    status ENUM('pending', 'confirmed', 'completed', 'cancelled', 'no-show') DEFAULT 'pending',
    type ENUM('online', 'in-person', 'hybrid') DEFAULT 'online',
    location VARCHAR(255),
    meeting_link VARCHAR(500),
    meeting_password VARCHAR(100),
    topic VARCHAR(255),
    notes TEXT,
    student_notes TEXT,
    tutor_notes TEXT,
    materials TEXT,
    recording_url VARCHAR(500),
    price DECIMAL(10,2) NOT NULL,
    payment_status ENUM('pending', 'paid', 'refunded', 'failed') DEFAULT 'pending',
    payment_method VARCHAR(50),
    payment_id VARCHAR(255),
    cancellation_reason TEXT,
    cancelled_by ENUM('student', 'tutor', 'system'),
    cancelled_at DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (tutor_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    INDEX idx_student (student_id),
    INDEX idx_tutor (tutor_id),
    INDEX idx_date (session_date),
    INDEX idx_status (status),
    INDEX idx_payment (payment_status),
    INDEX idx_datetime (session_date, start_time),
    CHECK (start_time < end_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Session reminders
CREATE TABLE session_reminders (
    id INT PRIMARY KEY AUTO_INCREMENT,
    session_id INT NOT NULL,
    reminder_type ENUM('email', 'sms', 'push') DEFAULT 'email',
    reminder_time DATETIME NOT NULL,
    sent BOOLEAN DEFAULT FALSE,
    sent_at DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (session_id) REFERENCES sessions(id) ON DELETE CASCADE,
    INDEX idx_reminder_time (reminder_time),
    INDEX idx_sent (sent)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- Reviews and Ratings Tables
-- ========================================

-- Reviews
CREATE TABLE reviews (
    id INT PRIMARY KEY AUTO_INCREMENT,
    session_id INT UNIQUE NOT NULL,
    student_id INT NOT NULL,
    tutor_id INT NOT NULL,
    rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
    comment TEXT,
    knowledge_rating INT CHECK (knowledge_rating >= 1 AND knowledge_rating <= 5),
    communication_rating INT CHECK (communication_rating >= 1 AND communication_rating <= 5),
    punctuality_rating INT CHECK (punctuality_rating >= 1 AND punctuality_rating <= 5),
    helpfulness_rating INT CHECK (helpfulness_rating >= 1 AND helpfulness_rating <= 5),
    is_public BOOLEAN DEFAULT TRUE,
    is_anonymous BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (session_id) REFERENCES sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (tutor_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_tutor_rating (tutor_id, rating),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Review replies
CREATE TABLE review_replies (
    id INT PRIMARY KEY AUTO_INCREMENT,
    review_id INT NOT NULL,
    user_id INT NOT NULL,
    reply TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (review_id) REFERENCES reviews(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_review (review_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- Messaging System Tables
-- ========================================

-- Conversations
CREATE TABLE conversations (
    id INT PRIMARY KEY AUTO_INCREMENT,
    type ENUM('direct', 'group') DEFAULT 'direct',
    name VARCHAR(255),
    participant_ids JSON NOT NULL,
    last_message_id INT,
    last_message_at DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_participants ((CAST(participant_ids AS CHAR(255))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Messages
CREATE TABLE messages (
    id INT PRIMARY KEY AUTO_INCREMENT,
    conversation_id INT NOT NULL,
    sender_id INT NOT NULL,
    content TEXT,
    type ENUM('text', 'image', 'file', 'system') DEFAULT 'text',
    attachments JSON,
    is_read BOOLEAN DEFAULT FALSE,
    read_at DATETIME,
    is_delivered BOOLEAN DEFAULT FALSE,
    delivered_at DATETIME,
    is_edited BOOLEAN DEFAULT FALSE,
    edited_at DATETIME,
    is_deleted BOOLEAN DEFAULT FALSE,
    deleted_at DATETIME,
    reply_to INT,
    reactions JSON,
    metadata JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (reply_to) REFERENCES messages(id) ON DELETE SET NULL,
    INDEX idx_conversation (conversation_id),
    INDEX idx_sender (sender_id),
    INDEX idx_created (created_at),
    INDEX idx_read (is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Message attachments
CREATE TABLE message_attachments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    message_id INT NOT NULL,
    file_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    file_size INT NOT NULL,
    file_type VARCHAR(100),
    mime_type VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE,
    INDEX idx_message (message_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- Notifications Table
-- ========================================

CREATE TABLE notifications (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    type ENUM(
        'session_request', 
        'session_confirmed', 
        'session_reminder',
        'session_cancelled',
        'session_completed',
        'message',
        'review',
        'review_reply',
        'payment',
        'verification',
        'system'
    ) NOT NULL,
    title VARCHAR(255),
    content TEXT NOT NULL,
    related_id INT,
    related_type VARCHAR(50),
    is_read BOOLEAN DEFAULT FALSE,
    read_at DATETIME,
    is_clicked BOOLEAN DEFAULT FALSE,
    clicked_at DATETIME,
    action_url VARCHAR(500),
    icon VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id),
    INDEX idx_user_read (user_id, is_read),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- Payment Tables
-- ========================================

-- Payments
CREATE TABLE payments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    session_id INT NOT NULL,
    user_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    currency VARCHAR(3) DEFAULT 'USD',
    payment_method ENUM('card', 'paypal', 'bank_transfer', 'wallet') NOT NULL,
    payment_status ENUM('pending', 'processing', 'completed', 'failed', 'refunded') DEFAULT 'pending',
    transaction_id VARCHAR(255),
    payment_details JSON,
    refund_amount DECIMAL(10,2) DEFAULT 0.00,
    refund_reason TEXT,
    refunded_at DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (session_id) REFERENCES sessions(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_session (session_id),
    INDEX idx_user (user_id),
    INDEX idx_status (payment_status),
    INDEX idx_transaction (transaction_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Wallets (for tutor earnings)
CREATE TABLE wallets (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT UNIQUE NOT NULL,
    balance DECIMAL(10,2) DEFAULT 0.00,
    total_earned DECIMAL(10,2) DEFAULT 0.00,
    total_withdrawn DECIMAL(10,2) DEFAULT 0.00,
    currency VARCHAR(3) DEFAULT 'USD',
    last_transaction_at DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Wallet transactions
CREATE TABLE wallet_transactions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    wallet_id INT NOT NULL,
    type ENUM('credit', 'debit') NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    balance_after DECIMAL(10,2) NOT NULL,
    description TEXT,
    reference_id INT,
    reference_type VARCHAR(50),
    status ENUM('pending', 'completed', 'failed') DEFAULT 'completed',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (wallet_id) REFERENCES wallets(id) ON DELETE CASCADE,
    INDEX idx_wallet (wallet_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- Tutor Application Tables
-- ========================================

-- Tutor applications
CREATE TABLE tutor_applications (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    status ENUM('pending', 'reviewing', 'approved', 'rejected') DEFAULT 'pending',
    education TEXT,
    experience TEXT,
    qualifications TEXT,
    subjects JSON,
    hourly_rate DECIMAL(10,2),
    availability JSON,
    teaching_philosophy TEXT,
    motivation TEXT,
    references JSON,
    documents JSON,
    reviewed_by INT,
    reviewed_at DATETIME,
    review_notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_user (user_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tutor application subjects
CREATE TABLE tutor_application_subjects (
    application_id INT NOT NULL,
    subject_id INT NOT NULL,
    proficiency_level ENUM('beginner', 'intermediate', 'advanced', 'expert') DEFAULT 'intermediate',
    
    PRIMARY KEY (application_id, subject_id),
    FOREIGN KEY (application_id) REFERENCES tutor_applications(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- Reports and Moderation Tables
-- ========================================

-- Reports
CREATE TABLE reports (
    id INT PRIMARY KEY AUTO_INCREMENT,
    reporter_id INT NOT NULL,
    reported_user_id INT NOT NULL,
    reported_session_id INT,
    reported_review_id INT,
    reason ENUM('spam', 'harassment', 'inappropriate', 'fake', 'other') NOT NULL,
    description TEXT,
    status ENUM('pending', 'investigating', 'resolved', 'dismissed') DEFAULT 'pending',
    moderation_notes TEXT,
    moderated_by INT,
    moderated_at DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (reported_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (reported_session_id) REFERENCES sessions(id) ON DELETE SET NULL,
    FOREIGN KEY (reported_review_id) REFERENCES reviews(id) ON DELETE SET NULL,
    FOREIGN KEY (moderated_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_status (status),
    INDEX idx_reported_user (reported_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- System Settings Table
-- ========================================

CREATE TABLE settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    setting_key VARCHAR(100) UNIQUE NOT NULL,
    setting_value TEXT,
    setting_type ENUM('text', 'number', 'boolean', 'json') DEFAULT 'text',
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================
-- Insert Sample Data
-- ========================================

-- Insert sample subjects
INSERT INTO subjects (name, slug, category, icon, popularity) VALUES
('Mathematics', 'mathematics', 'STEM', 'fa-calculus', 100),
('Calculus I', 'calculus-i', 'STEM', 'fa-calculus', 90),
('Calculus II', 'calculus-ii', 'STEM', 'fa-calculus', 85),
('Linear Algebra', 'linear-algebra', 'STEM', 'fa-matrix', 80),
('Statistics', 'statistics', 'STEM', 'fa-chart-bar', 75),
('Physics', 'physics', 'STEM', 'fa-flask', 95),
('Quantum Physics', 'quantum-physics', 'STEM', 'fa-atom', 70),
('Chemistry', 'chemistry', 'STEM', 'fa-dna', 85),
('Organic Chemistry', 'organic-chemistry', 'STEM', 'fa-dna', 80),
('Biology', 'biology', 'STEM', 'fa-dna', 80),
('Computer Science', 'computer-science', 'STEM', 'fa-laptop-code', 98),
('Python', 'python', 'STEM', 'fa-code', 95),
('JavaScript', 'javascript', 'STEM', 'fa-code', 90),
('Web Development', 'web-development', 'STEM', 'fa-globe', 88),
('Data Science', 'data-science', 'STEM', 'fa-chart-line', 85),
('Machine Learning', 'machine-learning', 'STEM', 'fa-robot', 82),
('Engineering', 'engineering', 'STEM', 'fa-cogs', 75),
('Electrical Engineering', 'electrical-engineering', 'STEM', 'fa-bolt', 70),
('Mechanical Engineering', 'mechanical-engineering', 'STEM', 'fa-cog', 70),
('Languages', 'languages', 'Humanities', 'fa-language', 85),
('English', 'english', 'Humanities', 'fa-language', 90),
('Spanish', 'spanish', 'Humanities', 'fa-language', 80),
('French', 'french', 'Humanities', 'fa-language', 75),
('Business', 'business', 'Business', 'fa-briefcase', 80),
('Economics', 'economics', 'Business', 'fa-chart-line', 78),
('Finance', 'finance', 'Business', 'fa-dollar-sign', 75),
('Marketing', 'marketing', 'Business', 'fa-bullhorn', 70),
('Accounting', 'accounting', 'Business', 'fa-calculator', 72),
('History', 'history', 'Humanities', 'fa-landmark', 65),
('Literature', 'literature', 'Humanities', 'fa-book', 68),
('Philosophy', 'philosophy', 'Humanities', 'fa-brain', 60),
('Psychology', 'psychology', 'Social Sciences', 'fa-brain', 72),
('Sociology', 'sociology', 'Social Sciences', 'fa-users', 60),
('Political Science', 'political-science', 'Social Sciences', 'fa-landmark', 58);

-- Insert sample users (passwords are hashed versions of 'password123')
-- Note: In production, use proper password hashing
INSERT INTO users (username, email, password, full_name, bio, role, is_verified, email_verified, last_login) VALUES
('john_doe', 'john.doe@university.edu', '$2y$10$YourHashedPasswordHere', 'John Doe', 'Computer Science student passionate about learning and teaching.', 'student', TRUE, TRUE, NOW()),
('sarah_chen', 'sarah.chen@university.edu', '$2y$10$YourHashedPasswordHere', 'Dr. Sarah Chen', 'PhD in Applied Mathematics with 5+ years teaching experience.', 'tutor', TRUE, TRUE, NOW()),
('james_wilson', 'james.wilson@university.edu', '$2y$10$YourHashedPasswordHere', 'Prof. James Wilson', 'Physics researcher with focus on quantum mechanics.', 'tutor', TRUE, TRUE, NOW()),
('emily_rodriguez', 'emily.rodriguez@university.edu', '$2y$10$YourHashedPasswordHere', 'Emily Rodriguez', 'Software engineer at Google. Teaching programming fundamentals.', 'tutor', TRUE, TRUE, NOW()),
('michael_kim', 'michael.kim@university.edu', '$2y$10$YourHashedPasswordHere', 'Michael Kim', 'Chemistry PhD candidate passionate about making chemistry accessible.', 'tutor', FALSE, TRUE, NOW()),
('lisa_park', 'lisa.park@university.edu', '$2y$10$YourHashedPasswordHere', 'Dr. Lisa Park', 'Linguistics PhD. Native in English and Spanish.', 'tutor', TRUE, TRUE, NOW()),
('admin_user', 'admin@peertutor.com', '$2y$10$YourHashedPasswordHere', 'Admin User', 'System administrator', 'admin', TRUE, TRUE, NOW());

-- Insert sample tutor profiles
INSERT INTO tutor_profiles (user_id, hourly_rate, rating, total_reviews, total_sessions, total_students, languages, featured, verification_status, accepting_students) VALUES
(2, 45.00, 4.9, 124, 342, 156, '["English", "Mandarin"]', TRUE, 'approved', TRUE),
(3, 55.00, 4.8, 98, 215, 89, '["English"]', TRUE, 'approved', TRUE),
(4, 60.00, 5.0, 156, 412, 203, '["English", "Spanish"]', TRUE, 'approved', TRUE),
(5, 40.00, 4.7, 67, 143, 67, '["English", "Korean"]', FALSE, 'pending', TRUE),
(6, 50.00, 4.9, 203, 567, 234, '["English", "Spanish", "French"]', TRUE, 'approved', TRUE);

-- Insert tutor subjects
INSERT INTO tutor_subjects (tutor_id, subject_id, proficiency_level, experience_years) VALUES
(2, 1, 'expert', 8),
(2, 2, 'advanced', 6),
(2, 3, 'expert', 7),
(2, 4, 'advanced', 5),
(3, 6, 'expert', 9),
(3, 7, 'expert', 5),
(4, 11, 'expert', 6),
(4, 12, 'expert', 5),
(4, 13, 'advanced', 4),
(5, 8, 'advanced', 4),
(5, 9, 'intermediate', 3),
(6, 20, 'expert', 10),
(6, 21, 'expert', 8),
(6, 22, 'advanced', 5);

-- Insert tutor availability
INSERT INTO tutor_availability (tutor_id, day_of_week, start_time, end_time) VALUES
(2, 'Monday', '09:00:00', '17:00:00'),
(2, 'Tuesday', '09:00:00', '17:00:00'),
(2, 'Wednesday', '09:00:00', '17:00:00'),
(2, 'Thursday', '09:00:00', '17:00:00'),
(2, 'Friday', '09:00:00', '15:00:00'),
(3, 'Monday', '13:00:00', '21:00:00'),
(3, 'Wednesday', '13:00:00', '21:00:00'),
(3, 'Friday', '09:00:00', '17:00:00'),
(3, 'Saturday', '10:00:00', '16:00:00'),
(4, 'Tuesday', '18:00:00', '22:00:00'),
(4, 'Thursday', '18:00:00', '22:00:00'),
(4, 'Saturday', '09:00:00', '17:00:00'),
(4, 'Sunday', '10:00:00', '16:00:00');

-- Insert sample sessions
INSERT INTO sessions (student_id, tutor_id, subject_id, session_date, start_time, end_time, duration, status, type, topic, price, payment_status) VALUES
(1, 2, 2, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '14:00:00', '15:00:00', 60, 'confirmed', 'online', 'Integration Techniques', 45.00, 'paid'),
(1, 4, 12, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '16:30:00', '18:00:00', 90, 'pending', 'online', 'Python Data Structures', 60.00, 'pending'),
(1, 3, 7, DATE_SUB(CURDATE(), INTERVAL 5 DAY), '11:00:00', '12:00:00', 60, 'completed', 'online', 'Quantum Mechanics Basics', 55.00, 'paid');

-- Insert sample reviews
INSERT INTO reviews (session_id, student_id, tutor_id, rating, comment, knowledge_rating, communication_rating, punctuality_rating, helpfulness_rating) VALUES
(3, 1, 3, 5, 'Excellent explanation of quantum mechanics concepts! Very patient and knowledgeable.', 5, 5, 5, 5);

-- Insert sample messages
INSERT INTO conversations (type, participant_ids) VALUES
('direct', '[1,2]'),
('direct', '[1,4]'),
('direct', '[1,3]');

INSERT INTO messages (conversation_id, sender_id, content, is_read, created_at) VALUES
(1, 2, 'Hi John! I received your session request for Calculus II.', TRUE, DATE_SUB(NOW(), INTERVAL 60 MINUTE)),
(1, 1, 'Great! I\'m really struggling with integration techniques.', TRUE, DATE_SUB(NOW(), INTERVAL 55 MINUTE)),
(1, 2, 'No problem! We can focus on integration by parts and trigonometric substitution.', TRUE, DATE_SUB(NOW(), INTERVAL 50 MINUTE)),
(1, 1, 'Perfect! Those are exactly what I need help with.', TRUE, DATE_SUB(NOW(), INTERVAL 45 MINUTE)),
(1, 2, 'Great! I\'ll prepare some practice problems. See you tomorrow at 2 PM!', FALSE, DATE_SUB(NOW(), INTERVAL 30 MINUTE));

-- Insert sample notifications
INSERT INTO notifications (user_id, type, title, content, related_id) VALUES
(1, 'session_confirmed', 'Session Confirmed', 'Your Calculus II session with Dr. Sarah Chen has been confirmed.', 1),
(1, 'message', 'New Message', 'You have a new message from Dr. Sarah Chen', 5),
(2, 'session_request', 'New Session Request', 'John Doe has requested a session.', 2);

-- Insert system settings
INSERT INTO settings (setting_key, setting_value, setting_type, description) VALUES
('site_name', 'PeerTutor', 'text', 'Website name'),
('site_url', 'http://localhost/peertutor', 'text', 'Website URL'),
('admin_email', 'admin@peertutor.com', 'text', 'Administrator email'),
('support_email', 'support@peertutor.com', 'text', 'Support email'),
('currency', 'USD', 'text', 'Default currency'),
('platform_fee', '10', 'number', 'Platform fee percentage'),
('min_session_duration', '30', 'number', 'Minimum session duration in minutes'),
('max_session_duration', '180', 'number', 'Maximum session duration in minutes'),
('cancellation_hours', '24', 'number', 'Hours before session for free cancellation'),
('max_advance_booking_days', '30', 'number', 'Maximum days in advance for booking'),
('enable_notifications', 'true', 'boolean', 'Enable email notifications'),
('maintenance_mode', 'false', 'boolean', 'Maintenance mode status');

-- ========================================
-- Create Views for Common Queries
-- ========================================

-- View for tutor search
CREATE VIEW tutor_search_view AS
SELECT 
    u.id,
    u.full_name,
    u.username,
    u.avatar,
    u.bio,
    tp.hourly_rate,
    tp.rating,
    tp.total_reviews,
    tp.total_sessions,
    tp.total_students,
    tp.languages,
    tp.featured,
    tp.verification_status,
    GROUP_CONCAT(DISTINCT s.name) as subjects,
    GROUP_CONCAT(DISTINCT ts.proficiency_level) as proficiency_levels
FROM users u
INNER JOIN tutor_profiles tp ON u.id = tp.user_id
LEFT JOIN tutor_subjects ts ON u.id = ts.tutor_id
LEFT JOIN subjects s ON ts.subject_id = s.id
WHERE u.role = 'tutor' AND tp.verification_status = 'approved'
GROUP BY u.id;

-- View for tutor statistics
CREATE VIEW tutor_statistics AS
SELECT 
    t.user_id,
    t.total_sessions,
    t.total_students,
    t.total_reviews,
    t.rating,
    COUNT(DISTINCT s.id) as upcoming_sessions,
    AVG(s.duration) as avg_session_duration,
    SUM(CASE WHEN s.status = 'completed' THEN 1 ELSE 0 END) as completed_sessions,
    SUM(CASE WHEN s.status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_sessions
FROM tutor_profiles t
LEFT JOIN sessions s ON t.user_id = s.tutor_id AND s.session_date >= CURDATE()
GROUP BY t.user_id;

-- View for student statistics
CREATE VIEW student_statistics AS
SELECT 
    s.student_id,
    COUNT(DISTINCT s.id) as total_sessions,
    COUNT(DISTINCT s.tutor_id) as total_tutors,
    SUM(s.duration) as total_hours,
    AVG(r.rating) as avg_rating,
    SUM(CASE WHEN s.status = 'completed' THEN 1 ELSE 0 END) as completed_sessions,
    SUM(CASE WHEN s.status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_sessions
FROM sessions s
LEFT JOIN reviews r ON s.id = r.session_id
GROUP BY s.student_id;

-- ========================================
-- Create Indexes for Performance
-- ========================================

-- Additional indexes for better query performance
CREATE INDEX idx_sessions_date_status ON sessions(session_date, status);
CREATE INDEX idx_sessions_tutor_date ON sessions(tutor_id, session_date);
CREATE INDEX idx_sessions_student_date ON sessions(student_id, session_date);
CREATE INDEX idx_reviews_tutor_created ON reviews(tutor_id, created_at);
CREATE INDEX idx_notifications_user_read ON notifications(user_id, is_read, created_at);
CREATE INDEX idx_messages_conversation_created ON messages(conversation_id, created_at);
CREATE INDEX idx_payments_user_status ON payments(user_id, payment_status);
CREATE INDEX idx_payments_session