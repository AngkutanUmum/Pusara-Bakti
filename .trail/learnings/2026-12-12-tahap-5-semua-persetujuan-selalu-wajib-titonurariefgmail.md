---
title: "Tahap 5: semua persetujuan selalu wajib dan nomor login anggota hanya di data anggota"
author: Titonurariefgmail.com
date: 2026-12-12
branch: erd-tahap5-sistem
cost: { minutes: 1, tokens: 1635 }
id: l-cf462a93
scope: repo
status: active
src: agent
touches:
  - app/Services/PersetujuanService.php
  - app/Services/AkunAnggotaService.php
---

## Decided
- Tabel dan halaman Pengaturan persetujuan dihapus because ERD baru menetapkan semua jenis selalu wajib diputuskan Pimpinan; tidak ada lagi batas nominal.
- akun_anggota tidak lagi menyimpan no_wa because salinan nomor di akun dulu harus disinkronkan (hook Anggota::saved, lepasNomorBasi) dan sering basi; sekarang login, daftar, lupa sandi mencari anggota.no_wa lalu akunnya.
- disetujui_oleh/disetujui_pada dihapus because audit log sudah mencatat siapa yang mengubah status akun (user_id pada event updated).

## Watch out
- Tes tidak bisa lagi "mematikan" persetujuan, otherwise kas gagal dengan PersetujuanDiperlukanException; buat persetujuan disetujui dengan persetujuanDisetujuiUji()/belanjaUji().
- anggota.no_wa unik, so nomor almarhum harus dikosongkan dulu sebelum dipakai penerus.

In the code: app/Services/PersetujuanService.php::pakai, app/Services/AkunAnggotaService.php, TabelPengurus::cariNomorWa (mendukung kolom relasi anggota.no_wa).
