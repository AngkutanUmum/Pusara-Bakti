---
title: Never loop over a query with each() or chunk() when the loop changes what the query filters on
author: Titonurariefgmail.com
date: 2026-12-10
branch: main
cost: { minutes: 207, tokens: 905194 }
id: l-bbadba17
scope: repo
status: active
src: agent
touches:
  - tests/Feature/TagihanServiceTest.php
  - app/Services/TagihanService.php
  - app/Filament/Pages/PengaturanPersetujuan.php
  - app/Filament/Resources/AkunAnggotaResource.php
  - app/Filament/Resources/AkunAnggotaResource/Pages/ListAkunAnggota.php
  - app/Filament/Resources/AnggotaResource.php
  - app/Filament/Resources/AsetResource.php
  - app/Filament/Resources/KasTransaksiResource.php
  - app/Filament/Resources/KasusResource.php
  - app/Filament/Resources/PembayaranResource.php
---

## Decided
- Bulk jobs that loop over a query whose filter is changed by the loop itself page by id (lazyById / chunkById), never by offset.
- SQLite uses WAL, IMMEDIATE transactions and a 5 s busy timeout. With the defaults (DEFERRED, rollback journal) a transaction that reads then writes could fail at once with "database is locked" when another request wrote its session/cache row at the same moment.
- DESIGN.md asks for olive #6B8E23. White text on it is 3.8:1 and cream text 3.1:1, below WCAG AA 4.5:1, and the theme contrast tests reject it. We use #4F6B1B (white 6.1:1, cream 5.0:1) for primary and the sidebar.
- Sidebar group labels stay full cream, not the 60% cream the design file suggests, for the same reason.
- Fraunces italic is only for the admin login heading, loaded by a render hook scoped to the login page.
- Deploy with `rsync -avz --no-owner --no-group`, exclude `database/*.sqlite*`, never `--delete`, and `chown www-data:www-data database database/database.sqlite*` on the server every deploy.

## Tried and ruled out
- Query ->each(): it pages by offset in pages of 1000. Generating yearly bills filtered on "has no bill this year" drops each processed member from the result, so page 2 skips everyone left. Production billed exactly 1000 of 1033 members for 2026 and 2027; the newest members (highest ids) got no bill and could not pay.
- Plain `rsync -avz` from the Mac as root: `-a` copies the Mac owner (uid 501, group staff) onto every file, including the database folder. www-data could then no longer create SQLite's -wal/-shm files, so with WAL mode pages and the queue worker failed ("unable to open database file"; pusara-queue showed failed).

## Watch out
- The bug stays hidden below 1000 rows, and running the action again only bills the next 1000.

In the code: app/Services/TagihanService.php buatUntukTahun uses ->lazyById()->each(); regression test buatUntukTahun_mencakup_semua_anggota_lebih_dari_1000 in tests/Feature/TagihanServiceTest.php.
- WAL keeps recent commits in database.sqlite-wal until a checkpoint. The rsync deploy must exclude `database.sqlite*`, not just `database.sqlite`, or a deploy with --delete can wipe saves that only live in the WAL file.
- Config is cached in production: run `php artisan config:cache` after deploying a database config change.
- Code comments that mention MySQL REPEATABLE READ locking predate the SQLite choice; on SQLite the IMMEDIATE mode is what serializes writers.

In the code: config/database.php ('sqlite' connection: busy_timeout 5000, journal_mode wal, transaction_mode IMMEDIATE).
- Changing the primary or sidebar colour: run the theme contrast tests; they guard every text/background pair.

In the code: config/tema_staff.php and config/tema_anggota.php (palette 'zaitun'), tests/Unit/TemaStaffTest.php, tests/Unit/TemaAnggotaTest.php, resources/css/filament/islamic-green.css (rules shared by both panels).
- Check after deploy: `systemctl is-active php8.3-fpm pusara-queue` and the login page returning 200.

In the code: deploy steps are in the local ops guide (docs/OPERASIONAL.md, section 1, "Memperbarui produksi"); server path /var/www/pusara.
