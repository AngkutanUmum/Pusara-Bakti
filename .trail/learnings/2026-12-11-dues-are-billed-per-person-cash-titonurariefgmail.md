---
title: "Dues are billed per person, cash starts from zero, and imported cash rows without an account stay blank for staff to fill"
author: Titonurariefgmail.com
date: 2026-12-11
branch: erd-tahap2-iuran-kas
cost: { minutes: 9, tokens: 54133 }
id: l-e3c10bc5
scope: repo
status: active
src: agent
touches:
  - docs/superpowers/plans/2026-12-11-erd-baru-tahap2-iuran-kas.md
---

## Decided
- Yearly dues: one bill per living, active person in a family card (children included), billed to the head. Confirmed by the user even though a 5-person family now owes 5x the old per-family amount.
- No opening balance, no "old" cash account, no opening-balance row: cash balances start from zero.
- The workbooks in the repo are training data only. The real workbook loaded at deploy has an unknown format, so both import paths (RT sheets and the dues-upload page) are kept with minimal changes until it arrives.
- Imported cash rows: use an "Akun" column when the sheet has one; otherwise the account is left empty, an import issue is logged, and staff fill it in later. Manual entry still requires an account.

## Tried and ruled out
- Per-family billing (one bill per head): rejected by the user.
- Defaulting imported rows to cash or BSI, or converting the old ledger's opening balance into a row: rejected; the user wants no opening balance and no guessed account.
- Deleting the RT-sheet payment import in favour of the upload page: postponed until the real workbook format is known.

## Watch out
- Because the account column is nullable, per-account balances exclude rows still missing an account while the total includes them.

In the code: plan docs/superpowers/plans/2026-12-11-erd-baru-tahap2-iuran-kas.md (PembayaranService::bayar, StatusIuranService, LedgerImporter, ImporIuran).
