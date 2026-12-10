<x-layouts.admin titulo="Segurança e estatísticas">
    <form method="POST" action="{{ route('admin.seguranca.update') }}" class="max-w-2xl space-y-4">
        @csrf
        @method('PUT')

        <section class="cartao space-y-4 p-5">
            <header>
                <h2 class="font-bold">Anti-robô (Cloudflare Turnstile)</h2>
                <p class="mt-1 text-sm text-zinc-600">
                    Verificação invisível no checkout, na reserva, no login e no "esqueci minha senha" do painel.
                    Crie um widget do tipo <strong>Invisível</strong> no painel da Cloudflare (Turnstile) com o domínio da loja e cole as duas chaves aqui.
                    Sem as duas chaves, a verificação fica desligada.
                </p>
                <p class="mt-2">
                    <span class="selo {{ $turnstileAtivo ? 'bg-emerald-100 text-emerald-800' : 'bg-zinc-200 text-zinc-700' }}">{{ $turnstileAtivo ? 'Ligado' : 'Desligado' }}</span>
                </p>
            </header>
            <x-campo nome="turnstile_site_key" rotulo="Site Key" :valor="$configuracoes->get('turnstile_site_key')" maxlength="100" autocomplete="off" />
            <x-campo nome="turnstile_secret" rotulo="Secret Key" tipo="password" maxlength="200" autocomplete="new-password"
                     :ajuda="$temSegredo ? 'Já cadastrada. Deixe em branco para manter.' : 'Fica guardada criptografada e nunca aparece de novo.'" />
            @if ($temSegredo)
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="remover_segredo" value="1"> Remover a Secret Key (desliga o anti-robô)
                </label>
            @endif
        </section>

        <section class="cartao space-y-4 p-5">
            <header>
                <h2 class="font-bold">Estatísticas de acesso (Cloudflare Web Analytics)</h2>
                <p class="mt-1 text-sm text-zinc-600">
                    Contagem de visitas sem cookies e sem banner (RNF-19), só nas páginas da loja. No painel da Cloudflare,
                    em Web Analytics, adicione o site e copie o token que aparece em <code>data-cf-beacon</code>. Vazio desliga.
                </p>
            </header>
            <x-campo nome="analytics_token" rotulo="Token do Web Analytics" :valor="$configuracoes->get('analytics_token')" maxlength="64" autocomplete="off" />
        </section>

        <button type="submit" class="btn btn-primario">Salvar</button>
    </form>
</x-layouts.admin>
