@props(['judul'])
<div class="overflow-x-auto rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
    <h3 class="mb-2 font-semibold">{{ $judul }}</h3>
    <table class="w-full text-sm">
        {{ $slot }}
    </table>
</div>
