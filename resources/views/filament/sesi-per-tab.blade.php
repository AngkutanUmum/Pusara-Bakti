{{-- Tab/browser baru yang tidak lewat halaman masuk di tab ini (sessionStorage kosong) dikeluarkan, lalu diminta masuk lagi. --}}
<form id="pb-keluar" method="post" action="{{ $logout }}" hidden>@csrf</form>
<script>
    if (! sessionStorage.getItem('pb-tab')) {
        document.documentElement.style.visibility = 'hidden';
        document.getElementById('pb-keluar').submit();
    }
</script>
