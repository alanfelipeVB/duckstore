{{--
    Patão estilizado (versão provisória do protótipo; o desenho oficial da atlética pode substituí-lo).
    humor: feliz | festa | triste | perdido     tom: vinho | branco (para fundos escuros)
--}}
@props(['humor' => 'feliz', 'tom' => 'vinho'])

@php
    $corpo = $tom === 'branco' ? '#ffffff' : '#741f35';
    $asa = $tom === 'branco' ? '#f1dde2' : '#5f1a2c';
    $dente = $tom === 'branco' ? '#741f35' : '#ffffff';
    $bico = '#f2a33a';
    $bicoSombra = '#d9831c';
    $contornoOlho = $tom === 'branco' ? '#4e1726' : 'none';
@endphp

<svg viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Patão, mascote da DuckStore" {{ $attributes }}>
    {{-- Pés --}}
    <path d="M70 178 l-14 10 h30 z M118 178 l-10 10 h30 z" fill="{{ $bico }}" />

    {{-- Corpo e cauda --}}
    <path d="M160 112 q22 -10 26 -26 q4 18 -10 40 z" fill="{{ $corpo }}" />
    <ellipse cx="102" cy="136" rx="64" ry="48" fill="{{ $corpo }}" />

    {{-- Asa (levantada na festa) --}}
    @if ($humor === 'festa')
        <path d="M132 116 q30 -38 48 -40 q-6 30 -36 52 z" fill="{{ $asa }}" />
    @else
        <ellipse cx="124" cy="138" rx="30" ry="20" transform="rotate(-12 124 138)" fill="{{ $asa }}" />
    @endif

    {{-- Emblema: dente no peito --}}
    <path transform="translate(70 128)" fill="{{ $dente }}"
          d="M0 4 q0 -8 8 -8 q4 0 6 3 q2 -3 6 -3 q8 0 8 8 q0 6 -4 12 l-2 10 q-1 4 -3 0 l-3 -9 q-1 -2 -3 0 l-3 9 q-2 4 -3 0 l-2 -10 q-4 -6 -4 -12 z" />

    {{-- Cabeça e topete --}}
    <circle cx="86" cy="70" r="40" fill="{{ $corpo }}" />
    <path d="M86 32 q-4 -14 6 -20 q-2 10 6 12 q-6 4 -12 8 z" fill="{{ $corpo }}" />

    {{-- Bico --}}
    <path d="M54 70 q-30 -6 -40 6 q4 12 38 12 z" fill="{{ $bico }}" />
    <path d="M14 76 q20 2 38 0 q-4 10 -36 4 z" fill="{{ $bicoSombra }}" />

    {{-- Olhos por humor --}}
    @switch($humor)
        @case('festa')
            <path d="M72 62 q8 -10 16 0" fill="none" stroke="{{ $tom === 'branco' ? '#4e1726' : '#ffffff' }}" stroke-width="5" stroke-linecap="round" />
            <circle cx="104" cy="82" r="6" fill="#f472b6" opacity=".55" />
            <g fill="{{ $bico }}">
                <rect x="150" y="30" width="8" height="8" rx="2" transform="rotate(20 154 34)" />
                <rect x="30" y="26" width="7" height="7" rx="2" transform="rotate(-25 33 29)" />
                <circle cx="176" cy="58" r="4" fill="#ffffff" />
                <circle cx="130" cy="20" r="4" />
            </g>
            @break
        @case('triste')
            <circle cx="80" cy="64" r="11" fill="#ffffff" stroke="{{ $contornoOlho }}" stroke-width="2.5" />
            <circle cx="77" cy="67" r="5.5" fill="#18181b" />
            <path d="M66 50 l22 6" stroke="{{ $tom === 'branco' ? '#4e1726' : '#ffffff' }}" stroke-width="4" stroke-linecap="round" />
            <path d="M74 84 q-4 8 0 12 q4 -4 0 -12 z" fill="#7dd3fc" />
            @break
        @case('perdido')
            <circle cx="80" cy="62" r="11" fill="#ffffff" stroke="{{ $contornoOlho }}" stroke-width="2.5" />
            <circle cx="83" cy="57" r="5.5" fill="#18181b" />
            <text x="132" y="44" font-size="44" font-weight="700" fill="{{ $bico }}" font-family="Arial, sans-serif">?</text>
            @break
        @default
            <circle cx="80" cy="62" r="11" fill="#ffffff" stroke="{{ $contornoOlho }}" stroke-width="2.5" />
            <circle cx="77" cy="62" r="5.5" fill="#18181b" />
            <circle cx="75" cy="60" r="1.8" fill="#ffffff" />
    @endswitch
</svg>
