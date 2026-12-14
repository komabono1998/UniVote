-- Where to email a voter's code, and whether their current code was emailed.
ALTER TABLE voters
    ADD email VARCHAR(190) NULL AFTER name,
    ADD code_emailed TINYINT(1) NOT NULL DEFAULT 0 AFTER code_hash;

-- Password reset links. Only a hash of each token is stored.
CREATE TABLE password_resets (
    token_hash  CHAR(64)     NOT NULL PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY (user_id, created_at),
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
