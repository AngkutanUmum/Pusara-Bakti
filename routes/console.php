<?php

use Illuminate\Support\Facades\Schedule;

// Backup database: harian 02:00 WIB, pembersihan mingguan (Minggu 00:00 WIB).
Schedule::command('backup:run')->dailyAt('02:00')->timezone('Asia/Jakarta');
Schedule::command('backup:clean')->weekly()->timezone('Asia/Jakarta');
