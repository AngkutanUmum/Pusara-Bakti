{{-- Gelembung validasi browser hilang sendiri dan bahasanya ikut HP; tanpa itu, pesan Indonesia dari server tampil menetap di bawah isian. --}}
<script>
    document.addEventListener('focusin', (e) => { if (e.target.form) e.target.form.noValidate = true; }, true);
    document.addEventListener('click', (e) => { const f = e.target.closest('button')?.form; if (f) f.noValidate = true; }, true);
</script>
