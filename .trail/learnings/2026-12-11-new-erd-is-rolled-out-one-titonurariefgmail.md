---
title: "New ERD is rolled out one group at a time; until phase 2, dues are billed to the family-card head only"
author: Titonurariefgmail.com
date: 2026-12-11
branch: erd-tahap1-kartu-keluarga
cost: { minutes: 24, tokens: 411804 }
id: l-eb13cc5e
scope: repo
status: active
src: agent
touches:
  - app/Console/Commands/ImportPb.php
  - app/Enums/JenisPerubahan.php
  - app/Enums/StatusAnggota.php
  - app/Filament/Anggota/Concerns/TerbatasPadaKkSendiri.php
  - app/Filament/Anggota/Pages/Beranda.php
  - app/Filament/Anggota/Pages/Profil.php
  - app/Filament/Anggota/Resources/KeluargaSayaResource.php
  - app/Filament/Anggota/Resources/PermintaanSayaResource/Pages/CreatePermintaanSaya.php
  - app/Filament/Resources/AkunAnggotaResource.php
---

## Decided
- The new ERD is applied per group (Kartu Keluarga → Iuran & Kas → Kasus → Inventaris → Sistem), each phase green before the next. Migrations are rewritten in place and deployed with migrate:fresh + re-import (data is dummy), never with data-moving migrations.
- Phase 1 interim rules until phase 2 rewrites billing: only the KK head (aktif, alive) gets yearly bills; a dependent's death case shows the head's arrears; "dibebankan penerus" moves unpaid bills to the new head.
- Succession = kartu_keluarga.kepala_id moves to a living member of the same KK; no new member row is created anymore.

## Tried and ruled out
- Symlinking vendor/ into a temporary git worktree to run old code: Composer's autoloader resolves to the main checkout's app/ and boot fails. Copy vendor and run composer dump-autoload in the worktree instead.

## Watch out
- Production is SQLite: foreignId()->constrained() adds no index, so FK columns used in queries need an explicit index, and down() must dropIndex before dropConstrainedForeignId or migrate:reset fails.
- Workbook rows marked "meninggal/alm" import as tidak_aktif with an import issue, because the ERD marks death only by tanggal_meninggal and the workbook has no date.

In the code: Anggota::scopeDitagih, KasusService::tunggakan/jadikanKepala, database/migrations/2026_12_02_000001_create_kartu_keluarga_anggota_tables.php, ledger rulings summarized in the phase-1 plan docs/superpowers/plans/2026-12-11-erd-baru-tahap1-kartu-keluarga.md.
