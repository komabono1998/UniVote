-- Wrong voting codes, used to slow down guessing. Only failures are kept, never
-- a valid code or anything that could tie a voter to a ballot.
CREATE TABLE code_attempts (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ip            VARCHAR(45)  NOT NULL,
    attempted_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY (ip, attempted_at),
    KEY (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
