<?php

namespace App\Console\Commands;

use App\Import\InventarisImporter;
use Illuminate\Console\Command;

class ImportInventaris extends Command
{
    protected $signature = 'import:inventaris {path : Berkas inventaris .xlsx}';

    protected $description = 'Impor daftar inventaris dari Excel (dan pastikan aset Ambulans ada)';

    public function handle(InventarisImporter $importer): int
    {
        $path = $this->argument('path');
        if (! is_file($path)) {
            $this->error("Berkas tidak ditemukan: {$path}");

            return self::FAILURE;
        }
        $h = $importer->impor($path);
        $this->info("Dibuat: {$h->dibuat}, dilewati: {$h->dilewati}, isu: {$h->isu}");

        return self::SUCCESS;
    }
}
