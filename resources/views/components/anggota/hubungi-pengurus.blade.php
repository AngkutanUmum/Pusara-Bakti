@props(['pesan' => 'Assalamualaikum, saya perlu bantuan akun Pusara Bakti.'])
@if (filled(config('dasbor.wa_pengurus')))
    <a href="{{ \App\Support\NomorWa::tautan(config('dasbor.wa_pengurus'), $pesan) }}" target="_blank" rel="noopener"
       {{ $attributes->class('flex min-h-[3rem] w-full items-center justify-center rounded-lg border-2 border-primary-700 px-4 py-2 text-center font-semibold text-primary-700') }}>
        Hubungi pengurus lewat WhatsApp
    </a>
@endif
