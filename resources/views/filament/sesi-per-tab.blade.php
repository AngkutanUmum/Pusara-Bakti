{{-- Tab/browser baru yang tidak lewat halaman masuk di tab ini (sessionStorage kosong) dikeluarkan, lalu diminta masuk lagi. --}}
<form id="pb-keluar" method="post" action="{{ $logout }}" hidden>@csrf</form>
<script>
    if (! sessionStorage.getItem('pb-tab')) {
        document.documentElement.style.visibility = 'hidden';
        document.getElementById('pb-keluar').submit();
    }
</script>

{{-- WCAG 2.2.1: peringatan 2 menit sebelum sesi habis karena tidak ada kegiatan, dengan pilihan memperpanjang. --}}
<dialog id="sesi-hampir-habis" class="sesi-dialog" aria-labelledby="sesi-judul" aria-describedby="sesi-isi">
    <h2 id="sesi-judul">Sesi hampir berakhir</h2>
    <p id="sesi-isi">Anda akan keluar otomatis dalam 2 menit karena tidak ada kegiatan. Isian yang belum disimpan bisa hilang.</p>
    <button type="button" id="sesi-lanjut">Lanjutkan</button>
</dialog>
<script>
    (() => {
        const menit = {{ (int) config('session.lifetime') }}, dialog = document.getElementById('sesi-hampir-habis');
        let peringatan, habis;
        const mulai = () => {
            clearTimeout(peringatan); clearTimeout(habis);
            peringatan = setTimeout(() => dialog.open || dialog.showModal(), (menit - 2) * 60000);
            habis = setTimeout(() => location.href = @js($masuk), menit * 60000);
        };
        document.getElementById('sesi-lanjut').addEventListener('click', async () => {
            await fetch(@js(route('sesi.perpanjang')), { credentials: 'same-origin' });
            dialog.close();
            mulai();
        });
        // Setiap permintaan Livewire memperpanjang sesi di server; sesi yang sudah habis (419) diarahkan ke halaman masuk, bukan dialog Inggris bawaan.
        const kaitkan = () => Livewire.hook('request', ({ succeed, fail }) => {
            succeed(() => mulai());
            fail(({ status, preventDefault }) => { if (status === 419) { preventDefault(); location.href = @js($masuk); } });
        });
        window.Livewire ? kaitkan() : document.addEventListener('livewire:init', kaitkan);
        mulai();
    })();
</script>
