<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function table_has_column(mysqli $conn, string $table, string $column): bool
{
    $safeTable = $conn->real_escape_string($table);
    $safeColumn = $conn->real_escape_string($column);
    $dbRes = $conn->query('SELECT DATABASE() AS db_name');
    $dbRow = $dbRes ? $dbRes->fetch_assoc() : null;
    $database = $dbRow['db_name'] ?? '';
    if ($database === '') {
        return false;
    }
    $safeDb = $conn->real_escape_string($database);

    $sql = "SELECT 1
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = '{$safeDb}'
              AND TABLE_NAME = '{$safeTable}'
              AND COLUMN_NAME = '{$safeColumn}'
            LIMIT 1";

    $result = $conn->query($sql);
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function table_exists(mysqli $conn, string $table): bool
{
    $safeTable = $conn->real_escape_string($table);
    $dbRes = $conn->query('SELECT DATABASE() AS db_name');
    $dbRow = $dbRes ? $dbRes->fetch_assoc() : null;
    $database = $dbRow['db_name'] ?? '';
    if ($database === '') {
        return false;
    }
    $safeDb = $conn->real_escape_string($database);

    $sql = "SELECT 1
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = '{$safeDb}'
              AND TABLE_NAME = '{$safeTable}'
            LIMIT 1";

    $result = $conn->query($sql);
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function table_has_index(mysqli $conn, string $table, string $indexName): bool
{
    $safeTable = $conn->real_escape_string($table);
    $safeIndex = $conn->real_escape_string($indexName);
    $result = $conn->query("SHOW INDEX FROM `{$safeTable}` WHERE Key_name = '{$safeIndex}'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function ensure_auth_schema(mysqli $conn): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    if (!table_exists($conn, 'admins')) {
        $conn->query(
            "CREATE TABLE admins (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(80) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }
    if (!table_has_index($conn, 'admins', 'idx_admins_username_unique')) {
        $conn->query("CREATE UNIQUE INDEX idx_admins_username_unique ON admins(username)");
    }

    if (!table_exists($conn, 'users')) {
        $conn->query(
            "CREATE TABLE users (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                first_name VARCHAR(100) NOT NULL,
                last_name VARCHAR(100) NOT NULL,
                email VARCHAR(190) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                role ENUM('student','teacher') NOT NULL DEFAULT 'student',
                email_verified_at DATETIME NULL,
                verification_token_hash CHAR(64) NULL,
                verification_expires_at DATETIME NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    if (!table_has_column($conn, 'users', 'first_name')) {
        $conn->query("ALTER TABLE users ADD COLUMN first_name VARCHAR(100) NOT NULL AFTER id");
    }
    if (!table_has_column($conn, 'users', 'last_name')) {
        $conn->query("ALTER TABLE users ADD COLUMN last_name VARCHAR(100) NOT NULL AFTER first_name");
    }
    if (!table_has_column($conn, 'users', 'email')) {
        $conn->query("ALTER TABLE users ADD COLUMN email VARCHAR(190) NOT NULL AFTER last_name");
    }
    if (!table_has_column($conn, 'users', 'password_hash')) {
        $conn->query("ALTER TABLE users ADD COLUMN password_hash VARCHAR(255) NOT NULL AFTER email");
    }
    if (!table_has_column($conn, 'users', 'role')) {
        $conn->query("ALTER TABLE users ADD COLUMN role ENUM('student','teacher') NOT NULL DEFAULT 'student' AFTER password_hash");
    }
    if (!table_has_column($conn, 'users', 'email_verified_at')) {
        $conn->query("ALTER TABLE users ADD COLUMN email_verified_at DATETIME NULL AFTER role");
    }
    if (!table_has_column($conn, 'users', 'verification_token_hash')) {
        $conn->query("ALTER TABLE users ADD COLUMN verification_token_hash CHAR(64) NULL AFTER email_verified_at");
    }
    if (!table_has_column($conn, 'users', 'verification_expires_at')) {
        $conn->query("ALTER TABLE users ADD COLUMN verification_expires_at DATETIME NULL AFTER verification_token_hash");
    }
    if (!table_has_column($conn, 'users', 'is_active')) {
        $conn->query("ALTER TABLE users ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER verification_expires_at");
    }
    if (!table_has_column($conn, 'users', 'created_at')) {
        $conn->query("ALTER TABLE users ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER is_active");
    }
    if (!table_has_column($conn, 'users', 'updated_at')) {
        $conn->query(
            "ALTER TABLE users
             ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
             ON UPDATE CURRENT_TIMESTAMP AFTER created_at"
        );
    }

    if (!table_has_index($conn, 'users', 'idx_users_role')) {
        $conn->query("CREATE INDEX idx_users_role ON users(role)");
    }
    if (!table_has_index($conn, 'users', 'idx_users_email_unique')) {
        $conn->query("CREATE UNIQUE INDEX idx_users_email_unique ON users(email)");
    }
    if (!table_has_index($conn, 'users', 'idx_users_verified')) {
        $conn->query("CREATE INDEX idx_users_verified ON users(email_verified_at)");
    }
    if (!table_has_index($conn, 'users', 'idx_users_verification_hash')) {
        $conn->query("CREATE INDEX idx_users_verification_hash ON users(verification_token_hash)");
    }

    if (!table_exists($conn, 'registration_email_verifications')) {
        $conn->query(
            "CREATE TABLE registration_email_verifications (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                email VARCHAR(190) NOT NULL UNIQUE,
                code_hash CHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                verified_at DATETIME NULL,
                consumed_at DATETIME NULL,
                attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    if (!table_has_column($conn, 'registration_email_verifications', 'email')) {
        $conn->query("ALTER TABLE registration_email_verifications ADD COLUMN email VARCHAR(190) NOT NULL");
    }
    if (!table_has_column($conn, 'registration_email_verifications', 'code_hash')) {
        $conn->query("ALTER TABLE registration_email_verifications ADD COLUMN code_hash CHAR(64) NOT NULL");
    }
    if (!table_has_column($conn, 'registration_email_verifications', 'expires_at')) {
        $conn->query("ALTER TABLE registration_email_verifications ADD COLUMN expires_at DATETIME NOT NULL");
    }
    if (!table_has_column($conn, 'registration_email_verifications', 'verified_at')) {
        $conn->query("ALTER TABLE registration_email_verifications ADD COLUMN verified_at DATETIME NULL");
    }
    if (!table_has_column($conn, 'registration_email_verifications', 'consumed_at')) {
        $conn->query("ALTER TABLE registration_email_verifications ADD COLUMN consumed_at DATETIME NULL");
    }
    if (!table_has_column($conn, 'registration_email_verifications', 'attempt_count')) {
        $conn->query("ALTER TABLE registration_email_verifications ADD COLUMN attempt_count INT UNSIGNED NOT NULL DEFAULT 0");
    }
    if (!table_has_column($conn, 'registration_email_verifications', 'created_at')) {
        $conn->query("ALTER TABLE registration_email_verifications ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
    }
    if (!table_has_column($conn, 'registration_email_verifications', 'updated_at')) {
        $conn->query(
            "ALTER TABLE registration_email_verifications
             ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
             ON UPDATE CURRENT_TIMESTAMP"
        );
    }

    if (!table_has_index($conn, 'registration_email_verifications', 'idx_reg_verify_email_unique')) {
        $conn->query("CREATE UNIQUE INDEX idx_reg_verify_email_unique ON registration_email_verifications(email)");
    }
    if (!table_has_index($conn, 'registration_email_verifications', 'idx_reg_verify_expires_at')) {
        $conn->query("CREATE INDEX idx_reg_verify_expires_at ON registration_email_verifications(expires_at)");
    }
    if (!table_has_index($conn, 'registration_email_verifications', 'idx_reg_verify_verified_at')) {
        $conn->query("CREATE INDEX idx_reg_verify_verified_at ON registration_email_verifications(verified_at)");
    }
}

function ensure_enrollments_schema(mysqli $conn): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    if (!table_has_column($conn, 'enrollments', 'status')) {
        $conn->query("ALTER TABLE enrollments ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'pending' AFTER photo");
    }

    if (!table_has_column($conn, 'enrollments', 'reference_code')) {
        $conn->query("ALTER TABLE enrollments ADD COLUMN reference_code VARCHAR(32) NULL AFTER id");
    }

    if (!table_has_column($conn, 'enrollments', 'updated_at')) {
        $conn->query(
            "ALTER TABLE enrollments
             ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
             ON UPDATE CURRENT_TIMESTAMP AFTER created_at"
        );
    }

    if (!table_has_column($conn, 'enrollments', 'email_verified_at')) {
        $conn->query("ALTER TABLE enrollments ADD COLUMN email_verified_at DATETIME NULL AFTER status");
    }

    if (!table_has_column($conn, 'enrollments', 'verification_token_hash')) {
        $conn->query("ALTER TABLE enrollments ADD COLUMN verification_token_hash CHAR(64) NULL AFTER email_verified_at");
    }

    if (!table_has_column($conn, 'enrollments', 'verification_expires_at')) {
        $conn->query("ALTER TABLE enrollments ADD COLUMN verification_expires_at DATETIME NULL AFTER verification_token_hash");
    }

    if (!table_has_column($conn, 'enrollments', 'review_note')) {
        $conn->query("ALTER TABLE enrollments ADD COLUMN review_note TEXT NULL AFTER status");
    }

    if (!table_has_column($conn, 'enrollments', 'reviewed_by')) {
        $conn->query("ALTER TABLE enrollments ADD COLUMN reviewed_by INT UNSIGNED NULL AFTER review_note");
    }

    if (!table_has_column($conn, 'enrollments', 'reviewed_at')) {
        $conn->query("ALTER TABLE enrollments ADD COLUMN reviewed_at DATETIME NULL AFTER reviewed_by");
    }

    $conn->query("UPDATE enrollments SET status = 'pending' WHERE status IS NULL OR status = ''");
    $conn->query("UPDATE enrollments SET status = 'pending' WHERE status NOT IN ('pending', 'approved', 'rejected')");
    $conn->query(
        "UPDATE enrollments
         SET reference_code = CONCAT('ENR-', DATE_FORMAT(COALESCE(created_at, NOW()), '%Y'), '-', LPAD(id, 6, '0'))
         WHERE reference_code IS NULL OR reference_code = ''"
    );

    if (!table_has_index($conn, 'enrollments', 'idx_enrollments_status')) {
        $conn->query("CREATE INDEX idx_enrollments_status ON enrollments(status)");
    }

    if (!table_has_index($conn, 'enrollments', 'idx_enrollments_reference_code')) {
        $conn->query("CREATE UNIQUE INDEX idx_enrollments_reference_code ON enrollments(reference_code)");
    }

    if (!table_has_index($conn, 'enrollments', 'idx_enrollments_created_at')) {
        $conn->query("CREATE INDEX idx_enrollments_created_at ON enrollments(created_at)");
    }

    if (!table_has_index($conn, 'enrollments', 'idx_enrollments_email')) {
        $conn->query("CREATE INDEX idx_enrollments_email ON enrollments(email)");
    }

    if (!table_has_index($conn, 'enrollments', 'idx_enrollments_verification_hash')) {
        $conn->query("CREATE INDEX idx_enrollments_verification_hash ON enrollments(verification_token_hash)");
    }

    if (!table_has_index($conn, 'enrollments', 'idx_enrollments_email_verified')) {
        $conn->query("CREATE INDEX idx_enrollments_email_verified ON enrollments(email_verified_at)");
    }

    if (!table_exists($conn, 'enrollment_events')) {
        $conn->query(
            "CREATE TABLE enrollment_events (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                enrollment_id INT UNSIGNED NOT NULL,
                event_type VARCHAR(40) NOT NULL,
                event_label VARCHAR(120) NOT NULL,
                event_note TEXT NULL,
                actor_role VARCHAR(20) NULL,
                actor_id INT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    if (!table_has_column($conn, 'enrollment_events', 'enrollment_id')) {
        $conn->query("ALTER TABLE enrollment_events ADD COLUMN enrollment_id INT UNSIGNED NOT NULL");
    }
    if (!table_has_column($conn, 'enrollment_events', 'event_type')) {
        $conn->query("ALTER TABLE enrollment_events ADD COLUMN event_type VARCHAR(40) NOT NULL");
    }
    if (!table_has_column($conn, 'enrollment_events', 'event_label')) {
        $conn->query("ALTER TABLE enrollment_events ADD COLUMN event_label VARCHAR(120) NOT NULL");
    }
    if (!table_has_column($conn, 'enrollment_events', 'event_note')) {
        $conn->query("ALTER TABLE enrollment_events ADD COLUMN event_note TEXT NULL");
    }
    if (!table_has_column($conn, 'enrollment_events', 'actor_role')) {
        $conn->query("ALTER TABLE enrollment_events ADD COLUMN actor_role VARCHAR(20) NULL");
    }
    if (!table_has_column($conn, 'enrollment_events', 'actor_id')) {
        $conn->query("ALTER TABLE enrollment_events ADD COLUMN actor_id INT UNSIGNED NULL");
    }
    if (!table_has_column($conn, 'enrollment_events', 'created_at')) {
        $conn->query("ALTER TABLE enrollment_events ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
    }

    if (!table_has_index($conn, 'enrollment_events', 'idx_enrollment_events_enrollment_id')) {
        $conn->query("CREATE INDEX idx_enrollment_events_enrollment_id ON enrollment_events(enrollment_id)");
    }
    if (!table_has_index($conn, 'enrollment_events', 'idx_enrollment_events_created_at')) {
        $conn->query("CREATE INDEX idx_enrollment_events_created_at ON enrollment_events(created_at)");
    }
}
