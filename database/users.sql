CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    phone VARCHAR(20) NOT NULL UNIQUE,
    avatar_path VARCHAR(255) NULL DEFAULT NULL,
    nickname VARCHAR(50) NULL DEFAULT NULL,
    full_name VARCHAR(120) NULL DEFAULT NULL,
    way_of_address ENUM('Mas', 'Cak', 'Pak', 'Abah', 'Mr.') NULL DEFAULT NULL,
    profile_completed_at DATETIME NULL DEFAULT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('user', 'admin', 'super_admin') NOT NULL DEFAULT 'user',
    can_appoint_super_admin TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('pending', 'approved', 'rejected', 'suspended') NOT NULL DEFAULT 'pending',
    approved_by INT UNSIGNED NULL,
    approved_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_approved_by
        FOREIGN KEY (approved_by) REFERENCES users(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
