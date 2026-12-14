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
C:\xampp\php\php.exe tests\auth_test.php
C:\xampp\php\php.exe tests\election_test.php
C:\xampp\php\php.exe tests\voter_test.php
C:\xampp\php\php.exe tests\vote_test.php
C:\xampp\php\php.exe tests\mail_test.php
C:
mpp\php\php.exe tests\deploy_test.php
C:
mpp\php\php.exe tests\staff_test.php
```

They sign up temporary organizations through the web pages and remove them afterwards.

## Deploying

See [DEPLOY.md](DEPLOY.md) for shared PHP hosting.

## Layout

| Folder | Contents |
| --- | --- |
| `public/` | The only web-served folder: front controller and assets |
| `app/` | Routes, controllers, views, core classes |
| `config/` | Settings |
| `database/` | Migration runner and SQL migrations |
| `storage/` | Logs |

## Design decisions

- **Tenancy:** each organization owns its organizers and elections. Every organizer query must filter by `organization_id`.
- **Voter access:** the organizer imports a voter list; each voter gets a one-time code, emailed to them or downloaded, and stored only as a hash.
- **Ballot types:** single choice only for now.
- **Secret ballot:** `ballots` has no voter reference, timestamp or sequential id. Casting a vote must, in one transaction, flip `voters.has_voted` from 0 to 1 (failing if it was already 1) and insert the ballot.
- **Schema changes:** add a new numbered file in `database/migrations/`; never edit one that has been applied.

## Roadmap

1. ~~Organization registration and organizer login~~ (done)
2. ~~Election, position and candidate management~~ (done; only drafts can be edited)
3. ~~Voter import and one-time codes~~ (done)
4. ~~Voting flow~~ (done; voters use `/vote`)
5. ~~Results and audit log~~ (done; results appear only after an election closes)

Going live: follow DEPLOY.md.
