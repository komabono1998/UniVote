-- Every organization is a tenant; everything else hangs off it.
CREATE TABLE organizations (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(150) NOT NULL,
    slug        VARCHAR(80)  NOT NULL UNIQUE,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Organizer accounts. Voters are not users.
CREATE TABLE users (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    organization_id  INT UNSIGNED NOT NULL,
    name             VARCHAR(150) NOT NULL,
    email            VARCHAR(190) NOT NULL UNIQUE,
    password_hash    VARCHAR(255) NOT NULL,
    role             ENUM('owner', 'admin') NOT NULL DEFAULT 'admin',
    created_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE elections (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    organization_id  INT UNSIGNED NOT NULL,
    title            VARCHAR(200) NOT NULL,
    description      TEXT         NULL,
    status           ENUM('draft', 'open', 'closed') NOT NULL DEFAULT 'draft',
    starts_at        DATETIME     NULL,
    ends_at          DATETIME     NULL,
    created_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY (organization_id, status),
    FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A position or question on the ballot. Version 1 is single choice only.
CREATE TABLE positions (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    election_id  INT UNSIGNED NOT NULL,
    title        VARCHAR(200) NOT NULL,
    sort_order   INT          NOT NULL DEFAULT 0,
    UNIQUE KEY (id, election_id),
    FOREIGN KEY (election_id) REFERENCES elections (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE candidates (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    position_id  INT UNSIGNED NOT NULL,
    name         VARCHAR(150) NOT NULL,
    description  TEXT         NULL,
    sort_order   INT          NOT NULL DEFAULT 0,
    UNIQUE KEY (id, position_id),
    FOREIGN KEY (position_id) REFERENCES positions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Eligible voters per election. Only a hash of the one-time code is stored.
CREATE TABLE voters (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    election_id  INT UNSIGNED NOT NULL,
    identifier   VARCHAR(190) NOT NULL,
    name         VARCHAR(150) NULL,
    code_hash    CHAR(64)     NULL UNIQUE,
    has_voted    TINYINT(1)   NOT NULL DEFAULT 0,
    UNIQUE KEY (election_id, identifier),
    FOREIGN KEY (election_id) REFERENCES elections (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- SECRET BALLOT: never add a voter reference, timestamp or sequential id here.
-- The id must be random (random_bytes(16)) so rows cannot be ordered by cast time.
CREATE TABLE ballots (
    id           BINARY(16)   NOT NULL PRIMARY KEY,
    election_id  INT UNSIGNED NOT NULL,
    UNIQUE KEY (id, election_id),
    FOREIGN KEY (election_id) REFERENCES elections (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The composite keys make the database reject a choice that mixes elections or positions.
-- The primary key allows one choice per position on a ballot.
CREATE TABLE ballot_choices (
    ballot_id     BINARY(16)   NOT NULL,
    election_id   INT UNSIGNED NOT NULL,
    position_id   INT UNSIGNED NOT NULL,
    candidate_id  INT UNSIGNED NOT NULL,
    PRIMARY KEY (ballot_id, position_id),
    FOREIGN KEY (ballot_id, election_id)    REFERENCES ballots (id, election_id),
    FOREIGN KEY (position_id, election_id)  REFERENCES positions (id, election_id),
    FOREIGN KEY (candidate_id, position_id) REFERENCES candidates (id, position_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Organizer actions only. Never log which voter cast which ballot.
CREATE TABLE audit_log (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    organization_id  INT UNSIGNED NOT NULL,
    user_id          INT UNSIGNED NULL,
    action           VARCHAR(80)  NOT NULL,
    details          TEXT         NULL,
    created_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY (organization_id, created_at),
    FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
