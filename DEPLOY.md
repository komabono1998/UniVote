# Putting UniVote on shared PHP hosting

## What your host needs

- PHP 8.2 or newer with `pdo_mysql`, `mbstring` and `openssl` (`gd` recommended, for shrinking candidate photos)
- MariaDB or MySQL (UniVote has only been tested on MariaDB 10.4)
- Apache or LiteSpeed with `.htaccess` and URL rewriting
- An SSL certificate (most hosts include a free one)
- Outgoing SMTP allowed to your mail provider (some hosts block it)

## 1. Build the package (on your computer)

```
C:\xampp\php\php.exe bin\build-release.php
```

This creates `dist/univote.zip` and `dist/install.sql`. Your `config/local.php` is not included.

## 2. Database

1. In the hosting control panel, create a database and a database user with a strong password, and give that user access to that database.
2. Open phpMyAdmin, select the new, empty database, and import `dist/install.sql`.

## 3. Files

1. Turn on SSL for your domain.
2. Upload `univote.zip` to the site's folder (often `public_html`) and extract it there. Check that the `.htaccess` files arrived; turn on "show hidden files" to see them.
3. If the host lets you choose the document root, point it at the `public` folder. If not, leave it: the top `.htaccess` sends every request into `public/`.

## 4. Settings

On the server, copy `config/local.production.example.php` to `config/local.php` and fill in your address, database and mail details. Keep `debug` set to `false`.

## 5. Check it

| Open | Expect |
| --- | --- |
| `https://your-domain/health` | `{"status":"ok"}` |
| `http://your-domain/` | Redirects to `https://` |
| `https://your-domain/config/local.php` | Forbidden or not found, **never** the file's contents or a blank page |
| `https://your-domain/storage/logs/app.log` | Forbidden or not found |
| `https://your-domain/storage/uploads/` | Forbidden or not found |

Then register your organization. If the confirmation email arrives, mail works. Run a small test election from start to results before a real one.

If something fails, read `storage/logs/app.log` in the host's file manager. `storage/logs`, `storage/sessions` and `storage/uploads` must be writable.

## Common problems

- **Every page except the home page says "Not found" (installed in a subfolder):** add `RewriteBase /your-folder/` under `RewriteEngine On` in the top `.htaccess`, and `RewriteBase /your-folder/public/` in `public/.htaccess`.
- **Redirect loop:** the host is not telling PHP the request is HTTPS. Ask the host, or temporarily set `app_url` to `http://` while you sort it out.
- **No email:** the host may block SMTP ports. Ask them, or use the mail account the host provides.

## Backups

Use the host's backup tool or phpMyAdmin's export, and keep copies somewhere else.

**Time them around elections.** Comparing copies of the database taken while voting is running can show who voted between them and which ballots appeared, which breaks ballot secrecy. Back up before an election opens and after it closes, switch off automatic database backups during voting if you can, and delete any taken in between.

## Updating later

Back up first, then upload the new files over the old ones (your `config/local.php` is not in the package, so it is kept). If `database/migrations/` has files that are new since your last upload, import each one in phpMyAdmin in number order.

### Updating to the Bootstrap release

This release adds `006_code_attempts.sql` and `007_pause_voters_candidate_profiles.sql`. With no election open: back up, import both in phpMyAdmin in that order, then upload the new files. Make sure `storage/uploads` exists and is writable. Candidate photos live there, so include that folder in your file backups.

If your host offers cron jobs, schedule `php bin/cleanup.php` daily. `bin/` is not in the package, so upload that one file to the same place first.

### Updating from the first release

This release changes the database. With no election open: back up, import `database/migrations/005_roles_approval_timezone.sql` in phpMyAdmin (from the new package), then upload the new files. Import any lower-numbered file you have not imported before it. Afterwards, check each organisation's time zone under **Settings**.

## Limits of shared hosting

The hosting company controls the server and database, so it could in principle read or change anything, including tracing votes. For elections where that matters, use a server you control.
