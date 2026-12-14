-- A paused election keeps its ballots and voter list but accepts no votes until resumed.
ALTER TABLE elections
    MODIFY status ENUM('draft', 'open', 'paused', 'closed') NOT NULL DEFAULT 'draft';

-- A longer statement for voters to read, and a photo stored under storage/uploads.
ALTER TABLE candidates
    ADD manifesto TEXT NULL AFTER description,
    ADD photo VARCHAR(80) NULL AFTER manifesto;
