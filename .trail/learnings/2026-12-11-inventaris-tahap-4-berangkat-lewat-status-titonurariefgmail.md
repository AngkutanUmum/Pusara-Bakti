---
title: "Inventaris tahap 4: berangkat lewat status Pengiriman, belanja barang lewat persetujuan lalu Catat belanja"
author: Titonurariefgmail.com
date: 2026-12-11
branch: erd-tahap4-inventaris
cost: { minutes: 57, tokens: 1678292 }
id: l-813a8c00
scope: repo
status: active
src: agent
touches:
  - app/Enums/JenisPersetujuan.php
  - app/Exports/RekapKasusExport.php
  - app/Filament/Anggota/Concerns/TerbatasPadaKkSendiri.php
  - app/Filament/Resources/KasTransaksiResource.php
  - app/Filament/Resources/KasusResource.php
  - app/Filament/Resources/KasusResource/Pages/PenutupanKasus.php
  - app/Filament/Resources/KasusResource/Pages/ViewKasus.php
  - app/Filament/Resources/KasusResource/RelationManagers/BiayaRelationManager.php
---

## Decided
- Tidak ada tombol "Berangkat": saat kasus masuk status Pengiriman (atau melompatinya) aset gudang dicek dan dicatat di pemakaian_aset. Bahan baru keluar stok saat tutup kasus (jumlah_terpakai).
- Inventaris tidak menyimpan uang. Pembelian/perbaikan berbiaya: ajukan dari halaman Aset/Bahan (barang + jumlah_barang + perkiraan biaya) -> pimpinan setuju -> bendahara "Catat belanja" di menu Persetujuan -> kas keluar + mutasi masuk / aset.jumlah naik / baris perbaikan sedang_diperbaiki.
- Perbaikan tanpa biaya dan mutasi stok manual (sumbangan/koreksi) tetap boleh, tanpa kas (keputusan pengguna).
- Rusak saat tutup kasus hanya menambah aset.jumlah_rusak; tidak lagi membuat Perbaikan otomatis.

## Watch out
- Paket barang dihapus; barang kasus diisi di form buat kasus (barang.aset_ID / barang.bahan_ID), ambulans/tandu otomatis dari config dasbor.ambulans_aset / tandu_aset.

In the code: app/Services/PengadaanService.php, KasusService::berangkat/ubahStatus, app/Filament/Support/AksiPengadaan.php, tests helper belanjaUji() di tests/Pest.php.
