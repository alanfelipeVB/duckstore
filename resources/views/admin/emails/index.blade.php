<x-layouts.admin titulo="E-mails">
    <div class="grid gap-4 lg:grid-cols-3">
        <form method="POST" action="{{ route('admin.emails.update') }}" class="cartao space-y-4 p-6 lg:col-span-2">
            @csrf
            @method('PUT')
            <p @class(['rounded-lg p-3 text-sm', 'bg-emerald-50 text-emerald-900' => $configurado, 'bg-amber-50 text-amber-900' => ! $configurado])>
                @if ($configurado)
                    Os e-mails saem pelo Brevo, em nome de “{{ App\Modulos\Notificacoes\ConfiguracaoEmail::NOME_REMETENTE }}”.
                @else
                    Os e-mails ainda <strong>não</strong> saem de verdade: cadastre o remetente e o acesso SMTP do Brevo. Até lá, ficam registrados aqui e no log do servidor.
                @endif
            </p>
            <h2 class="font-semibold">Acesso ao Brevo (SMTP)</h2>
            <p class="text-xs text-zinc-500">No Brevo: Configurações → SMTP e API → aba SMTP. O remetente precisa ser um e-mail do domínio verificado no Brevo. A chave fica criptografada e não aparece de novo: deixe vazio para manter a atual. As respostas dos clientes vão para o e-mail de contato (Aparência e contatos).</p>
            <x-campo nome="email_remetente" rotulo="E-mail remetente" tipo="email" :valor="$configuracoes->get('email_remetente')" maxlength="190" ajuda="Ex.: loja@duckstore.com.br" />
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="sm:col-span-2"><x-campo nome="smtp_host" rotulo="Servidor SMTP" :valor="$configuracoes->get('smtp_host')" maxlength="190" required /></div>
                <x-campo nome="smtp_porta" rotulo="Porta" tipo="number" :valor="$configuracoes->get('smtp_porta')" required />
            </div>
            <x-campo nome="smtp_usuario" rotulo="Usuário SMTP (login)" :valor="$configuracoes->get('smtp_usuario')" maxlength="190" autocomplete="off" />
            <div>
                <x-campo nome="smtp_chave" rotulo="Chave SMTP" tipo="password" maxlength="300" autocomplete="new-password" :placeholder="$temChave ? '•••••••• (cadastrada)' : 'não cadastrada'" />
                @if ($temChave)
                    <label class="mt-1 flex items-center gap-2 text-xs text-zinc-600">
                        <input type="checkbox" name="remover_chave" value="1" class="accent-vinho-700"> Apagar a chave cadastrada
                    </label>
                @endif
            </div>
            <button class="btn btn-primario">Salvar</button>
        </form>

        <aside class="space-y-4">
            <section class="cartao space-y-3 p-5 text-sm">
                <h2 class="font-semibold">E-mail de teste</h2>
                <p class="text-zinc-600">Envia agora um exemplo para {{ auth()->user()->email }}.</p>
                @error('teste') <p class="text-red-700" role="alert">{{ $message }}</p> @enderror
                <form method="POST" action="{{ route('admin.emails.teste') }}">
                    @csrf
                    <button class="btn btn-secundario w-full">Enviar e-mail de teste</button>
                </form>
            </section>
            <section class="cartao p-5 text-sm">
                <h2 class="mb-1 font-semibold">Modelos ({{ count($modelos) }})</h2>
                <p class="mb-2 text-xs text-zinc-500">Prévia com dados de exemplo. Os marcados “em breve” ficam ativos quando as telas deles existirem.</p>
                <ul class="space-y-1">
                    @foreach ($modelos as $tipo => $modelo)
                        <li class="flex justify-between gap-2">
                            <a href="{{ route('admin.emails.previa', $tipo) }}" target="_blank" class="text-vinho-700 hover:underline">{{ $modelo['rotulo'] }}</a>
                            @unless ($modelo['ligado']) <span class="text-xs text-zinc-500">em breve</span> @endunless
                        </li>
                    @endforeach
                </ul>
            </section>
        </aside>
    </div>

    <section class="cartao mt-4 p-5">
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-semibold">Envios</h2>
            <nav class="flex gap-2 text-sm">
                <a href="{{ route('admin.emails.index') }}" class="selo {{ $filtro === null ? 'bg-vinho-700 text-white' : 'bg-zinc-100 text-zinc-800' }}">Todos</a>
                @foreach (App\Models\Email::STATUS as $chave => $rotulo)
                    <a href="{{ route('admin.emails.index', ['status' => $chave]) }}" class="selo {{ $filtro === $chave ? 'bg-vinho-700 text-white' : 'bg-zinc-100 text-zinc-800' }}">{{ $rotulo }}{{ $chave === 'falhou' && $falhas ? ' · '.$falhas : '' }}</a>
                @endforeach
            </nav>
        </div>
        @include('admin.emails.partials.lista', ['envios' => $envios, 'mostrarPedido' => true])
        <div class="mt-3">{{ $envios->links() }}</div>
    </section>
</x-layouts.admin>
