{{--
    Ilustração de peça usada no protótipo no lugar das fotos (no M4 entram fotos reais por cor).
    tipo: camiseta | moletom | shorts | jaleco     cor: chave de Vitrine::CORES
--}}
@props(['tipo' => 'camiseta', 'cor' => 'vinho'])

@php
    $c = \App\Support\Prototipo\Vitrine::CORES[$cor] ?? \App\Support\Prototipo\Vitrine::CORES['vinho'];
    $fill = $c['hex'];
    $detalhe = $c['escura'] ? 'rgba(255,255,255,.85)' : '#741f35';
    $sombra = 'rgba(0,0,0,.14)';
@endphp

<svg viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" {{ $attributes }}>
    @switch($tipo)
        @case('moletom')
            <path d="M72 32 Q100 2 128 32 Q100 50 72 32 Z" fill="{{ $fill }}" stroke="{{ $sombra }}" stroke-width="2" />
            <path d="M70 32 L46 40 L26 84 L18 166 L40 170 L54 102 L54 180 L146 180 L146 102 L160 170 L182 166 L174 84 L154 40 L130 32 Q100 54 70 32 Z"
                  fill="{{ $fill }}" stroke="{{ $sombra }}" stroke-width="2" />
            <path d="M74 140 h52 l6 32 h-64 z" fill="{{ $sombra }}" />
            <path d="M94 40 v22 M106 40 v22" stroke="{{ $detalhe }}" stroke-width="2" stroke-linecap="round" />
            <circle cx="100" cy="98" r="14" fill="none" stroke="{{ $detalhe }}" stroke-width="3" />
            <path d="M93 98 q0 -5 4 -5 q3 0 3 2 q0 -2 3 -2 q4 0 4 5 q0 3 -2 6 l-1 4 q-1 2 -2 0 l-2 -4 l-2 4 q-1 2 -2 0 l-1 -4 q-2 -3 -2 -6z" fill="{{ $detalhe }}" />
            @break
        @case('shorts')
            <path d="M48 46 L152 46 L164 150 L112 154 L100 96 L88 154 L36 150 Z" fill="{{ $fill }}" stroke="{{ $sombra }}" stroke-width="2" />
            <path d="M48 46 L152 46 L153 58 L47 58 Z" fill="{{ $sombra }}" />
            <path d="M96 58 q-2 12 -8 14 M104 58 q2 12 8 14" fill="none" stroke="{{ $detalhe }}" stroke-width="2" stroke-linecap="round" />
            <path d="M150 120 L160 148" stroke="{{ $detalhe }}" stroke-width="4" />
            <path d="M50 120 L40 148" stroke="{{ $detalhe }}" stroke-width="4" />
            @break
        @case('jaleco')
            <path d="M74 20 L48 30 L30 80 L22 160 L42 164 L56 96 L54 192 L146 192 L144 96 L158 164 L178 160 L170 80 L152 30 L126 20 L100 70 Z"
                  fill="{{ $fill }}" stroke="rgba(0,0,0,.2)" stroke-width="2" />
            <path d="M74 20 L100 70 L86 92 L66 34 Z M126 20 L100 70 L114 92 L134 34 Z" fill="rgba(0,0,0,.08)" stroke="rgba(0,0,0,.18)" stroke-width="1.5" />
            <path d="M100 70 V192" stroke="rgba(0,0,0,.18)" stroke-width="1.5" />
            <g fill="rgba(0,0,0,.25)"><circle cx="106" cy="110" r="2.5" /><circle cx="106" cy="138" r="2.5" /><circle cx="106" cy="166" r="2.5" /></g>
            <path d="M64 150 h24 v20 h-24 z M112 150 h24 v20 h-24 z" fill="none" stroke="rgba(0,0,0,.18)" stroke-width="1.5" />
            <text x="125" y="104" text-anchor="middle" font-size="9" font-style="italic" fill="#741f35" font-family="Georgia, serif">Dra. Ana</text>
            @break
        @default
            <path d="M70 30 L40 40 L14 70 L38 92 L52 80 L52 178 L148 178 L148 80 L162 92 L186 70 L160 40 L130 30 Q100 52 70 30 Z"
                  fill="{{ $fill }}" stroke="{{ $sombra }}" stroke-width="2" />
            <path d="M70 30 Q100 52 130 30" fill="none" stroke="{{ $sombra }}" stroke-width="5" />
            <circle cx="100" cy="100" r="22" fill="none" stroke="{{ $detalhe }}" stroke-width="3" />
            <path d="M89 100 q0 -8 7 -8 q4 0 4 3 q0 -3 4 -3 q7 0 7 8 q0 5 -3 9 l-2 7 q-1 3 -3 0 l-3 -6 l-3 6 q-2 3 -3 0 l-2 -7 q-3 -4 -3 -9z" fill="{{ $detalhe }}" />
            <text x="100" y="140" text-anchor="middle" font-size="11" font-weight="700" letter-spacing="2" fill="{{ $detalhe }}" font-family="Arial, sans-serif">ODONTO</text>
    @endswitch
</svg>
