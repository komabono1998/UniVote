-- Failed organizer logins, used to slow down password guessing.
CREATE TABLE login_attempts (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email         VARCHAR(190) NOT NULL,
    ip            VARCHAR(45)  NOT NULL,
    attempted_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY (ip, email, attempted_at),
    KEY (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
