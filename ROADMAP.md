# UniVote: specification compared with what is built

Based on the "Key Functionalities and System Overview" specification (Bono Technologies), as of 14 December 2026.

| Spec area | Built | Missing |
| --- | --- | --- |
| 2.1 Organisations | Self-registration with approval, separate data, dashboard, staff accounts | Profile and branding, departments and branches, subscriptions |
| 2.2 Roles | Super Administrator, Organisation Administrator, Election Manager, Returning Officer, Auditor | Polling Station Officer, Candidate; voters use codes instead of accounts |
| 2.3 Voters | Per-election list, CSV import, unique identifier, duplicate detection, emailed codes, adding and editing single voters, search | Organisation-wide register, Excel import, groups and eligibility, phone verification, reports |
| 2.4 Candidates | Name, description, assignment to a position, photos, manifestos | Nomination and approval, eligibility checks, withdrawal |
| 2.5 Elections | Create, schedule, several positions, open, pause, resume and close | Approval workflow, custom voting rules, eligibility rules, publication settings |
| 2.6 Online voting | Code sign-in, mobile layout, photos and manifestos on the ballot, review, duplicate prevention, confirmation page | List of a voter's elections, receipts |
| 2.7 Polling stations | Nothing | All of it |
| 2.8 Monitoring | Registered voters, number voted, turnout percentages while open, dashboard | Online versus supervised, station statistics, alerts |
| 2.9 Results | Automatic count, per position, abstentions, ties, CSV, live count while open (in steps of 10 ballots), final after closing | Certification, publication to voters, PDF and Excel export |
| 2.10 Security | HTTPS, hashed credentials, one vote per code, limit on wrong codes, identity kept apart from ballots, audit log, role restrictions | Tamper-evident log, automated backups, recount procedure |
| 3 Additional | Email notifications | SMS, branding, multiple languages, payments, support tools, API, custom URLs |
| 4 Technology | PHP, MariaDB, Bootstrap 5 (bundled), XAMPP, automated tests on GitHub Actions | |

## Proposed phases

1. **Accounts and foundations:** ~~roles and permissions, staff accounts, Super Administrator with organisation approval, time zone per organisation, Bootstrap 5 interface~~ (done). The Polling Station Officer role arrives with phase 3, and Candidate accounts with phase 2.
2. **Election depth:** ~~candidate photos and manifestos, pause and resume, single-voter editing and search~~ (done); voter register with groups and eligibility, Excel import, certification and publication, PDF and Excel export.
3. **Supervised voting:** polling stations, officers, supervised sessions, incident reports.
4. **Oversight:** monitoring dashboard, tamper-evident audit log, receipts, recount procedure, branding.
5. **Commercial:** SMS, subscriptions and payments, languages, API, custom URLs, support.

## Points to settle

- **Time zone:** each organisation now picks its own under Settings. Existing ones use the server's `timezone` setting until they do.
- **Privacy wording:** the app does not show anyone a voter's selections, but whoever controls the server or database could still trace or change votes. The specification's promise should say so unless the design is strengthened.
- **Receipts (2.6):** a receipt must not show or prove how someone voted, or votes can be bought or coerced.
- **Voter accounts (2.2, 2.6):** voters currently use one-time codes without accounts. Listing "my elections" needs accounts or another way to identify returning voters.
- **Invalid ballots (2.9):** the electronic ballot cannot be submitted invalid, so there are only valid ballots and abstentions.
- **Outside services:** SMS and payments need providers chosen by Bono Technologies.

Done since: election types with templates, voter groups (three levels) with group-only positions, multiple seats, motions (simple majority or two thirds), weighted votes, quorum, and turnout per group.
