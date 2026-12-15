# UniVote

Online voting for many organizations. Plain PHP 8.2 and MariaDB, no Composer or Node.

## Setup (XAMPP)

1. Start Apache and MySQL in the XAMPP control panel.
2. From the project folder, create the database:

   ```
   C:\xampp\php\php.exe database\migrate.php
   ```

3. Optional: copy `config/local.example.php` to `config/local.php` for local settings.
4. Open <http://localhost/UniVote/>. <http://localhost/UniVote/health> checks the database connection.
5. Optional: create your own account without going through sign-up or email. It asks for the password, so it never sits in a file or your command history:

   ```
   C:\xampp\php\php.exe bin\create-account.php you@example.com "Your organisation" "Your name"
   ```

   Run it again for the same email to set a new password.

## Email

Password reset and emailed voting codes need an SMTP account. Fill in `app_url` and `mail` in `config/local.php` (never commit that file), then check it:

```
C:\xampp\php\php.exe bin\mail-test.php you@example.com
```

`app_url` is the address voters will click, so it must be reachable from their devices.

Once mail is set up, new organizers must confirm their email. Without it, accounts work immediately. Sign-ups are limited per network address (`signups_per_hour`); behind a reverse proxy, make sure PHP sees the visitor's address and not the proxy's.

## Roles and approval

Staff roles and what each may do are listed in `app/Core/Role.php`. Owners and administrators add staff under **Staff**.

To approve organisations yourself, register your own account first, then add its email to `super_admins` in `config/local.php`:

```php
'super_admins' => ['you@example.com'],
```

A **Platform** link then appears for that account, and new organisations wait for approval.

## Tests

With MySQL running and the database migrated (the tests start their own web server and send no real mail):

```
C:\xampp\php\php.exe bin\run-tests.php
```

This checks every PHP file for syntax errors, then runs each `tests/*_test.php`. To run only some, name them: `bin\run-tests.php vote voter`. They sign up temporary organizations through the web pages and remove them afterwards. GitHub runs the same command on every push (`.github/workflows/tests.yml`).

For a quick local server without Apache: `C:\xampp\php\php.exe -S 127.0.0.1:8000 -t public public\index.php`.

## Housekeeping

The app tidies up expired links and old rate-limit records as it goes. On a busy server, also run `bin/cleanup.php` once a day (cron, or Task Scheduler on Windows); it removes those plus abandoned sign-ups and stale session files.

## Deploying

See [DEPLOY.md](DEPLOY.md) for shared PHP hosting.

## Layout

| Folder | Contents |
| --- | --- |
| `public/` | The only web-served folder: front controller and assets |
| `app/` | Routes, controllers, views, core classes |
| `config/` | Settings |
| `database/` | Migration runner and SQL migrations |
| `storage/` | Logs, sessions and candidate photos (never served directly) |
| `bin/` | Command-line tools: tests, cleanup, release build, mail check |

## Design decisions

- **Tenancy:** each organization owns its organizers and elections. Every organizer query must filter by `organization_id`.
- **Voter access:** the organizer imports a voter register; each voter gets a one-time code, emailed to them or downloaded, and stored only as a hash. To vote, a voter enters their voter ID and code together, and both must match the same row of that election's register, so a code on its own is not enough. Each code votes once: casting flips `has_voted` in the same transaction as the ballot.
- **Ballot types:** single choice only for now.
- **Interface:** Bootstrap 5, bundled in `public/assets/vendor/bootstrap` (no CDN, so the Content-Security-Policy stays `'self'`). Confirmations use `<details>` and work without JavaScript.
- **Pausing:** a paused election keeps its ballots and accepts no votes until resumed. Pausing waits for ballots being cast, like closing.
- **Candidate photos:** stored in `storage/uploads` under random names and served by `/photos/{name}`. With PHP's GD extension they are shrunk to 800 px and re-saved, which also strips location data.
- **Any kind of election:** creating an election starts with its type (student or school, association or AGM, cooperative, SACCO or company, community, or custom), which fills in group names, suggested positions and motions, weighted votes and a quorum. All of it can be changed.
- **Voter groups:** up to three levels, named per election (College → Faculty → Class, Region → Branch, District → Sub-county → Parish). Groups are typed as paths (`College of Science / Physics`) on the groups page or in a fourth column of the voter import. A position can be limited to one group, and only voters in that group or below see it; one click makes a position for every group of a level, such as a representative for each faculty. Results show turnout per group.
- **Positions:** a position can have several seats (voters choose up to that many; ties for the last seat are flagged), or be a motion with Yes and No that passes by simple majority or two thirds. Abstentions are stored, so each position's percentages are of the ballots that had it.
- **Weighted votes and quorum:** in a weighted election each voter has a weight (shares or units, fifth column of the import) and their ballot counts that much. A quorum is a percentage of voters (or of weight) that must vote; results say whether it was reached.
- **Voting codes as documents:** codes are generated from the register as PDF slips to print (eight per A4 page, with name, voter ID, code, voting address, times, steps and the election's instructions), an Excel workbook or CSV. The PDF and Excel writers are plain PHP, so no extension or library is needed. Code emails carry the same link, times, steps and instructions.
- **Public voting:** an election can be open to anyone with its link (`/v/<code>`), with no register: one vote per device (a random token in a cookie, with an optional daily limit per network address), or one vote per confirmed email address (the voter receives a one-time code). The pageant/people's choice type starts this way. Ballots stay anonymous: neither the device token nor the address is stored with a ballot.
- **Results:** final results appear when an election is closed. While it is open or paused, staff who may see results can watch a live count (switch per election, on by default). The live count only moves on after at least `live_results_every` new ballots (default 10), so nobody can match a change in the count to the person who just voted. The page refreshes itself every 10 seconds (`public/assets/live.js`).
- **Upgrades:** if the code is newer than the database, pages explain that `database/migrate.php` needs running, and `/health` answers 503 until it has.
- **Wrong voting codes:** limited per network address (`code_failures_per_15_minutes`, default 50, generous because a campus often shares one address). Only failures are recorded.
- **Secret ballot:** `ballots` has no voter reference, timestamp or sequential id. Casting a vote must, in one transaction, flip `voters.has_voted` from 0 to 1 (failing if it was already 1) and insert the ballot.
- **Schema changes:** add a new numbered file in `database/migrations/`; never edit one that has been applied.

## Roadmap

1. ~~Organization registration and organizer login~~ (done)
2. ~~Election, position and candidate management~~ (done; only drafts can be edited)
3. ~~Voter import and one-time codes~~ (done)
4. ~~Voting flow~~ (done; voters use `/vote`)
5. ~~Results and audit log~~ (done; results appear only after an election closes)

Going live: follow DEPLOY.md.
