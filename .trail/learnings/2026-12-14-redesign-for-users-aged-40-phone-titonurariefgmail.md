---
title: "Redesign for users aged 40+: phone dashboard shows only what needs action, delete lives on the edit page"
author: Titonurariefgmail.com
date: 2026-12-14
branch: main
cost: { minutes: 1, tokens: 1784 }
id: l-a185df66
scope: repo
status: active
src: agent
touches:
  - config/tema_staff.php
  - config/tema_anggota.php
  - resources/css/filament/admin/theme.css
  - resources/css/filament/anggota/theme.css
  - app/Providers/Filament/AdminPanelProvider.php
---

## Decided
- Whole app (both panels) is redesigned for users aged 40+. Admin work mostly on Android phones, money work on PC.
- Keep the Islamic Green identity (krem, zaitun, Plus Jakarta Sans, Fraunces titles), light mode only, 18px text / 48px touch targets. Improve clarity; do not enlarge further.
- All pengurus roles get 18px/48px; the per-role size profile goes away.
- Pengurus Beranda on phones shows only items that need action (pending approvals, running cases, arrears). Full figures stay on the PC Beranda.
- Admin lists on phones become compact cards; tapping a card opens edit; Hapus exists only on the edit page.
- Money lists (kas, tagihan, laporan) stay tables; on PC rows are denser with right-aligned tabular amounts.
- Work in four phases, one commit each, with user review between: critique → shared theme → phone cards → per-screen fixes.

## Tried and ruled out
- Beranda on phones as one compact card per group: rejected by the user in favour of action-only.
- Keeping every Beranda card and only tightening spacing: still too long (page was ~8,400px at 390px wide).
- Hapus kept on the card behind a menu: rejected; too easy to hit next to Ubah.

## Watch out
- The member panel background shows grey, not krem: the krem is set on body and Filament's layout background covers it.
- The kas table at 1280px squeezes the Uraian column and cuts off the last action column.

In the code: config/tema_staff.php ('peran' profiles), config/tema_anggota.php, resources/css/filament/admin/theme.css, resources/css/filament/anggota/theme.css, app/Providers/Filament/AdminPanelProvider.php (CSS variables per role).
