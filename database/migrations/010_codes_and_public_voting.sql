-- Instructions for voters (shown on code slips, in code emails and on the ballot), and public voting.

-- access: register (only voters on the register, with a code), public_device (anyone with the
-- link, one vote per device) or public_email (anyone with the link who confirms an email
-- address, one vote per address). public_slug is the hard-to-guess part of the public link.
-- public_ip_limit: at most this many public votes from one network address, if set.
ALTER TABLE elections
    ADD voter_instructions TEXT NULL AFTER description,
    ADD access ENUM('register', 'public_device', 'public_email') NOT NULL DEFAULT 'register' AFTER type,
    ADD public_slug CHAR(16) NULL UNIQUE AFTER access,
    ADD public_ip_limit SMALLINT UNSIGNED NULL AFTER public_slug;

-- Devices that have voted in a public election. Only a hash of a random token kept in the
-- device's cookie is stored, never which ballot it cast.
CREATE TABLE public_devices (
    election_id  INT UNSIGNED NOT NULL,
    token_hash   CHAR(64)     NOT NULL,
    PRIMARY KEY (election_id, token_hash),
    FOREIGN KEY (election_id) REFERENCES elections (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Public votes and email requests per network address, for the optional limit. Old rows are
-- removed by bin/cleanup.php.
CREATE TABLE public_attempts (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    election_id  INT UNSIGNED NOT NULL,
    ip           VARCHAR(45)  NOT NULL,
    kind         ENUM('vote', 'email') NOT NULL,
    attempted_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY (election_id, ip, kind),
    KEY (attempted_at),
    FOREIGN KEY (election_id) REFERENCES elections (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
