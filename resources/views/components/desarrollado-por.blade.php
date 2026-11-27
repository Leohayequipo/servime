{{-- Firma de la empresa que desarrolla ServiME.
     `claro` usa el logo con letras claras, para fondos oscuros. --}}
@props(['claro' => false])

<div {{ $attributes->merge(['class' => 'flex flex-col gap-2']) }}>
    <span class="text-xs">Desarrollado por</span>
    <a href="https://thefarofactory.com.ar" target="_blank" rel="noopener"
       class="inline-block transition-opacity opacity-90 hover:opacity-100"
       aria-label="The Faro Factory, ir al sitio">
        <img src="{{ asset($claro ? 'images/thefarofactory-claro.svg' : 'images/thefarofactory.svg') }}"
             alt="The Faro Factory" width="146" height="36" loading="lazy" decoding="async"
             style="width:146px;height:36px;">
    </a>
</div>
