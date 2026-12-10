{{-- Anti-robô invisível da Cloudflare: só aparece se a Cloudflare pedir uma interação. --}}
@php $turnstile = app(App\Modulos\Seguranca\Turnstile::class); @endphp
@if ($turnstile->ativo())
    @once
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endonce
    <div class="cf-turnstile" data-sitekey="{{ $turnstile->siteKey() }}" data-appearance="interaction-only" data-language="pt-br" {{ $attributes }}></div>
@endif
