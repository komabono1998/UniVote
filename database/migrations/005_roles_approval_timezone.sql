-- Organisations that already exist stay approved. A NULL time zone means the app's default.
ALTER TABLE organizations
    ADD status ENUM('pending', 'approved', 'suspended') NOT NULL DEFAULT 'approved' AFTER slug,
    ADD timezone VARCHAR(64) NULL AFTER status;

-- Staff roles. Accounts are disabled rather than deleted, so the audit log keeps their names.
ALTER TABLE users
    MODIFY role ENUM('owner', 'admin', 'election_manager', 'returning_officer', 'auditor') NOT NULL DEFAULT 'auditor',
    ADD disabled_at TIMESTAMP NULL DEFAULT NULL AFTER role;

-- Invitations are password links that last longer than a normal reset.
ALTER TABLE password_resets ADD expires_at DATETIME NULL DEFAULT NULL AFTER user_id;
