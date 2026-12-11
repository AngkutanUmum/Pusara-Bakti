---
title: "Member address uses a free-text residential area with suggestions, not an area table or numeric RT/RW only"
author: Titonurariefgmail.com
date: 2026-12-11
branch: main
cost: { minutes: 13, tokens: 115817 }
id: l-017d23dc
scope: repo
status: active
src: agent
touches:
  - docs/superpowers/plans/2026-12-11-erd-baru-tahap1-kartu-keluarga.md
---

## Decided
- Duta Indah, Sigma, Cilepuk, Blok M and Intan Lestari are separate residential areas. A member's address gets a free-text `kawasan` (empty = same as the head of the family card) plus integer RW/RT, both optional.
- The form suggests areas already in use. Input that differs only in case or spaces is snapped to the existing value. A value that resembles an existing area (substring match either way) shows "did you mean"; a truly new area needs a confirmation pop-up before saving. The user asked for this.
- Gender (jenis_kelamin) is nullable in the DB but required in forms. Import leaves it empty and records one import issue per sheet so staff can fill it in later.
- Coordinator (korwil) table deferred: nothing reads it once status_ekonomi_oleh is gone.

## Tried and ruled out
- Integer-only RT/RW as the new ERD drew it: cannot represent Sigma/Cilepuk (not numbered RWs) or areas without an RT.
- A managed area lookup table (kode, nama, uses RT/RW): offered and recommended, but the user chose free text with suggestions plus confirmation.

## Watch out
- Typos can still create a new area if staff confirm the pop-up; keep the confirmation wording explicit.

In the code: plan docs/superpowers/plans/2026-12-11-erd-baru-tahap1-kartu-keluarga.md (Task 3: Anggota::daftarKawasan, Anggota::kawasanMirip); ERD docs/erd-pusara-bakti-baru.dbml to be updated in Task 7.
