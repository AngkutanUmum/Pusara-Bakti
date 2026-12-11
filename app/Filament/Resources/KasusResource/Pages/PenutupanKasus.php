<?php

namespace App\Filament\Resources\KasusResource\Pages;

use App\Enums\JenisAlmarhum;
use App\Enums\KeputusanTunggakan;
use App\Enums\StatusKasus;
use App\Filament\Resources\KasusResource;
use App\Models\Anggota;
use App\Models\Bahan;
use App\Models\Kasus;
use App\Services\KasusService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Validation\ValidationException;
use LogicException;

class PenutupanKasus extends Page
{
    use InteractsWithRecord;

    protected static string $resource = KasusResource::class;

    protected static string $view = 'filament.resources.kasus-resource.pages.penutupan-kasus';

    protected static ?string $title = 'Penutupan kasus';

    /** @var array{aset: array, bahan: array, keputusan_tunggakan: string, catatan: ?string, penerus_id: ?int} */
    public array $data = [];

    /** @var array<int, string> */
    public array $galat = [];

    /** @var array<int, string> */
    public array $menipis = [];

    public bool $selesai = false;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(auth()->user()?->bisaUbah(), 403);

        $this->data = ['aset' => [], 'bahan' => [], 'keputusan_tunggakan' => array_key_first($this->opsiKeputusan()), 'catatan' => null, 'penerus_id' => null];
        foreach ($this->record->items()->where('jumlah_dibawa', '>', 0)->get() as $i) {
            if ($i->jenis === 'aset' && $i->jumlah_baik === null) {
                $this->data['aset'][$i->id] = ['baik' => $i->jumlah_dibawa, 'rusak' => 0, 'hilang' => 0];
            } elseif ($i->jenis === 'bahan' && $i->jumlah_terpakai === null) {
                $this->data['bahan'][$i->id] = ['terpakai' => $i->jumlah_dibawa];
            }
        }
    }

    public function getTitle(): string
    {
        return 'Penutupan '.$this->record->nomor;
    }

    public function tertutup(): bool
    {
        return $this->record->status === StatusKasus::Ditutup;
    }

    /** Item yang sudah berangkat, dengan nama (untuk tampilan). */
    public function itemDibawa()
    {
        return $this->record->items()->with(['aset', 'bahan'])->where('jumlah_dibawa', '>', 0)->orderBy('id')->get();
    }

    public function tunggakan(): array
    {
        return app(KasusService::class)->tunggakan($this->record);
    }

    /** Keputusan tunggakan yang berlaku untuk kasus ini (nilai => label), aturan dari service. */
    public function opsiKeputusan(): array
    {
        $opsi = app(KasusService::class)->opsiKeputusan($this->record, $this->tunggakan()['tagihan']->isNotEmpty(), $this->calonPenerus() !== []);

        return collect($opsi)->mapWithKeys(fn (KeputusanTunggakan $o) => [$o->value => $o->label()])->all();
    }

    /** Aturan sama dengan service: hanya kepala KK; anggota KK lain yang hidup tanpa kasus terbuka. */
    public function calonPenerus(): array
    {
        if ($this->record->jenis_almarhum !== JenisAlmarhum::AnggotaUtama || $this->record->anggota_id === null) {
            return [];
        }
        $terbuka = Kasus::whereNotNull('anggota_id')->where('status', '!=', StatusKasus::Ditutup->value)->whereKeyNot($this->record->id)->pluck('anggota_id');
        $almarhum = $this->record->anggota;

        return Anggota::where('kartu_keluarga_id', $almarhum->kartu_keluarga_id)->whereKeyNot($almarhum->id)
            ->whereNull('tanggal_meninggal')
            ->whereNotIn('id', $terbuka)->orderBy('id')->pluck('nama', 'id')->all();
    }

    public function tutup(): void
    {
        abort_unless(auth()->user()?->bisaUbah(), 403);
        $this->galat = [];
        $svc = app(KasusService::class);
        $this->record->refresh();
        $tersimpan = 0;

        foreach ($this->record->items()->where('jumlah_dibawa', '>', 0)->get() as $i) {
            try {
                if ($i->jenis === 'aset' && $i->jumlah_baik === null && isset($this->data['aset'][$i->id])) {
                    $d = $this->data['aset'][$i->id];
                    $svc->catatPengembalianAset($i, (int) ($d['baik'] ?? 0), (int) ($d['rusak'] ?? 0), (int) ($d['hilang'] ?? 0));
                    $tersimpan++;
                } elseif ($i->jenis === 'bahan' && $i->jumlah_terpakai === null && isset($this->data['bahan'][$i->id])) {
                    $svc->catatBahanTerpakai($i, (int) ($this->data['bahan'][$i->id]['terpakai'] ?? 0));
                    $tersimpan++;
                }
            } catch (ValidationException $e) {
                $this->galat = array_merge($this->galat, collect($e->errors())->flatten()->all());
            } catch (LogicException $e) {
                $this->galat[] = $e->getMessage();
            }
        }
        try {
            $penerus = filled($this->data['penerus_id'] ?? null) ? Anggota::find($this->data['penerus_id']) : null;
            $svc->tutup($this->record, KeputusanTunggakan::tryFrom((string) ($this->data['keputusan_tunggakan'] ?? '')) ?? KeputusanTunggakan::TidakAda, $this->data['catatan'] ?: null, $penerus);
        } catch (ValidationException $e) {
            $this->galat = array_values(array_unique(array_merge($this->galat, collect($e->errors())->flatten()->all())));
        } catch (LogicException $e) {
            $this->galat[] = $e->getMessage();
        }

        $this->record->refresh();
        if ($this->galat !== []) {
            // Catatan item dicatat per item (transaksi sendiri), jadi yang berhasil tetap tersimpan walau penutupan gagal.
            $catatan = $tersimpan > 0 ? "\n\nCatatan {$tersimpan} item (pengembalian aset / bahan terpakai) sudah tersimpan; tidak perlu diisi ulang." : '';
            Notification::make()->danger()->title('Kasus belum bisa ditutup')->body(implode("\n", $this->galat).$catatan)->persistent()->send();

            return;
        }

        $this->menipis = Bahan::menipis()->orderBy('nama')->get()->map(fn (Bahan $b) => "{$b->nama} (stok {$b->stok()} {$b->satuan})")->all();
        $this->selesai = true;
        Notification::make()->success()->title('Kasus ditutup')->send();
    }
}
