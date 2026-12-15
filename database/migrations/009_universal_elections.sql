-- One system for every kind of election: a type that fills in sensible defaults, voter groups
-- (colleges, faculties, classes, branches, regions...), positions for one group only, several
-- seats, motions with Yes or No, weighted votes and a quorum.

-- type: student, association, cooperative, community or general. group_labels: the names of up
-- to three group levels as a JSON list, for example ["College", "Faculty", "Class"].
ALTER TABLE elections
    ADD type VARCHAR(20) NOT NULL DEFAULT 'general' AFTER description,
    ADD group_labels VARCHAR(255) NULL AFTER type,
    ADD weighted TINYINT(1) NOT NULL DEFAULT 0 AFTER live_results,
    ADD quorum_percent TINYINT UNSIGNED NULL AFTER weighted;

-- A tree of up to three levels. Groups belong to one election, like its voters.
CREATE TABLE voter_groups (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    election_id  INT UNSIGNED NOT NULL,
    parent_id    INT UNSIGNED NULL,
    name         VARCHAR(120) NOT NULL,
    level        TINYINT UNSIGNED NOT NULL DEFAULT 1,
    KEY (election_id, parent_id),
    FOREIGN KEY (election_id) REFERENCES elections (id) ON DELETE CASCADE,
    FOREIGN KEY (parent_id) REFERENCES voter_groups (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- weight: how much this voter's ballot counts when the election is weighted (shares, units).
ALTER TABLE voters
    ADD group_id INT UNSIGNED NULL AFTER name,
    ADD weight INT UNSIGNED NOT NULL DEFAULT 1 AFTER group_id,
    ADD FOREIGN KEY (group_id) REFERENCES voter_groups (id) ON DELETE SET NULL;

-- kind: candidates, or a motion answered Yes or No. seats: how many candidates win (choose up to
-- that many). group_id: only voters in that group, or in groups under it, see the position.
ALTER TABLE positions
    ADD kind ENUM('candidates', 'motion') NOT NULL DEFAULT 'candidates' AFTER title,
    ADD description TEXT NULL AFTER kind,
    ADD seats TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER description,
    ADD group_id INT UNSIGNED NULL AFTER seats,
    ADD pass_rule ENUM('majority', 'two_thirds') NOT NULL DEFAULT 'majority' AFTER group_id,
    ADD FOREIGN KEY (group_id) REFERENCES voter_groups (id) ON DELETE SET NULL;

-- The weight a ballot counts for. 1 unless the election is weighted.
ALTER TABLE ballots ADD weight INT UNSIGNED NOT NULL DEFAULT 1;

-- A ballot can now choose several candidates for one position.
ALTER TABLE ballot_choices DROP PRIMARY KEY, ADD PRIMARY KEY (ballot_id, position_id, candidate_id);

-- Abstentions are recorded, because a missing choice can also mean the position was not on that
-- voter's ballot (positions for one group only).
CREATE TABLE ballot_abstentions (
    ballot_id    BINARY(16)   NOT NULL,
    election_id  INT UNSIGNED NOT NULL,
    position_id  INT UNSIGNED NOT NULL,
    PRIMARY KEY (ballot_id, position_id),
    FOREIGN KEY (ballot_id, election_id)   REFERENCES ballots (id, election_id),
    FOREIGN KEY (position_id, election_id) REFERENCES positions (id, election_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ballots cast before this change had every position, and stored nothing for an abstention.
INSERT INTO ballot_abstentions (ballot_id, election_id, position_id)
    SELECT b.id, b.election_id, p.id
    FROM ballots b JOIN positions p ON p.election_id = b.election_id
    WHERE NOT EXISTS (SELECT 1 FROM ballot_choices c WHERE c.ballot_id = b.id AND c.position_id = p.id);

-- Live counts saved in the old format are made again on the next view.
DELETE FROM live_tallies;
