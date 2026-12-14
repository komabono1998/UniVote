-- Whether staff may watch the count while voting is open (they always see final results after closing).
ALTER TABLE elections ADD live_results TINYINT(1) NOT NULL DEFAULT 1 AFTER ends_at;

-- The last live count shown for an open election. It is only replaced after several more ballots,
-- so a change in the count cannot be matched to one voter. No times are stored here.
CREATE TABLE live_tallies (
    election_id  INT UNSIGNED NOT NULL PRIMARY KEY,
    ballots      INT UNSIGNED NOT NULL,
    tally        MEDIUMTEXT   NOT NULL,
    FOREIGN KEY (election_id) REFERENCES elections (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
