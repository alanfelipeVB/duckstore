@php
    use App\Modulos\Conteudo\Cores;
    use App\Support\Imagens;
    $logo = Imagens::url($config->get('logo'));
    $principal = old('cor_principal', $config->get('cor_principal'));
    $apoio = old('cor_apoio', $config->get('cor_apoio'));
@endphp

<x-layouts.admin titulo="Aparência e contatos">
    <form method="POST" action="{{ route('admin.loja.update') }}" enctype="multipart/form-data" class="space-y-6"
          x-data="{ principal: @js($principal), apoio: @js($apoio) }">
        @csrf
        @method('PUT')

        {{-- Logo --}}
        <section class="cartao space-y-4 p-6">
            <div>
                <h2 class="text-lg font-semibold">Logo</h2>
                <p class="text-sm text-zinc-600">Aparece no cabeçalho da loja, num círculo branco. Use uma imagem quadrada (PNG com fundo transparente fica melhor).</p>
            </div>
            <div class="flex flex-wrap items-center gap-4">
                <div class="grid size-20 shrink-0 place-items-center overflow-hidden rounded-full bg-white ring-1 ring-zinc-200">
                    @if ($logo)
                        <img src="{{ $logo }}" alt="Logo atual" class="size-full object-contain">
                    @else
                        <x-loja.patao class="size-16" />
                    @endif
                </div>
                <div class="min-w-0 flex-1 space-y-2">
                    <input type="file" name="logo" accept="image/png,image/jpeg,image/webp"
                           class="block w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-vinho-50 file:px-3 file:py-2 file:font-semibold file:text-vinho-800">
                    <p class="text-xs text-zinc-500">JPG, PNG ou WebP até 8 MB. {{ $logo ? '' : 'Sem logo enviado, a loja usa o Patão.' }}</p>
                    @error('logo') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                    @if ($logo)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="remover_logo" value="1" class="accent-vinho-700"> Remover logo e voltar a usar o Patão
                        </label>
                    @endif
                </div>
            </div>
        </section>

        {{-- Cores --}}
        <section class="cartao space-y-4 p-6">
            <div>
                <h2 class="text-lg font-semibold">Cores da loja</h2>
                <p class="text-sm text-zinc-600">Os tons mais claros e mais escuros são gerados a partir da cor principal. As cores do painel não mudam.</p>
            </div>

            @if ($alertas)
                <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
                    <p class="font-semibold">Atenção à leitura</p>
                    <ul class="mt-1 list-disc pl-5">
                        @foreach ($alertas as $alerta)
                            <li>{{ $alerta }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['cor_principal' => ['Cor principal', 'principal', Cores::PRINCIPAL_PADRAO], 'cor_apoio' => ['Cor de apoio', 'apoio', Cores::APOIO_PADRAO]] as $campo => [$rotulo, $modelo, $padrao])
                    <div>
                        <label for="{{ $campo }}" class="rotulo">{{ $rotulo }}</label>
                        <div class="flex items-center gap-2">
                            <input type="color" x-model="{{ $modelo }}" class="h-11 w-14 cursor-pointer rounded-lg border border-zinc-300 bg-white p-1" aria-label="Escolher {{ Str::lower($rotulo) }}">
                            <input id="{{ $campo }}" name="{{ $campo }}" x-model="{{ $modelo }}" maxlength="7" class="campo w-32 font-mono @error($campo) campo-erro @enderror">
                            <button type="button" @click="{{ $modelo }} = @js($padrao)" class="text-sm font-semibold text-vinho-700 hover:underline">Padrão</button>
                        </div>
                        @error($campo) <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </div>

            <div>
                <p class="rotulo">Prévia</p>
                <div class="overflow-hidden rounded-xl ring-1 ring-zinc-200">
                    <div class="flex items-center gap-2 px-4 py-3 text-white" :style="`background: ${principal}`">
                        <span class="titulo text-2xl">Duck<span :style="`color: ${apoio}`">Store</span></span>
                        <span class="selo ml-auto" :style="`background: ${apoio}; color: #1c1917`">Últimas unidades</span>
                    </div>
                    <div class="flex items-center gap-3 bg-white px-4 py-3">
                        <span class="btn text-white" :style="`background: ${principal}`">Adicionar ao carrinho</span>
                        <span class="font-bold" :style="`color: ${principal}`">R$ 59,90</span>
                    </div>
                </div>
                <p class="mt-1 text-xs text-zinc-500">Os avisos de contraste são conferidos ao salvar.</p>
            </div>
        </section>

        {{-- Contatos --}}
        <section class="cartao space-y-4 p-6">
            <h2 class="text-lg font-semibold">Contatos</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-campo nome="contato_instagram" rotulo="Instagram" :valor="$config->get('contato_instagram') ? '@'.$config->get('contato_instagram') : null"
                         placeholder="@atletica" ajuda="Usuário ou link do perfil." />
                <x-campo nome="contato_whatsapp" rotulo="WhatsApp da loja" tipo="tel" :valor="$config->get('contato_whatsapp') ? substr($config->get('contato_whatsapp'), 2) : null"
                         placeholder="38 99999-0000" ajuda="Com DDD." />
                <x-campo nome="contato_email" rotulo="E-mail de contato" tipo="email" :valor="$config->get('contato_email')"
                         ajuda="As respostas dos clientes aos e-mails da loja vão para este endereço." />
            </div>
        </section>

        {{-- Retirada --}}
        <section class="cartao space-y-4 p-6">
            <div>
                <h2 class="text-lg font-semibold">Retirada padrão</h2>
                <p class="text-sm text-zinc-600">Aparece no rodapé e é sugerido nos avisos de "pronto para retirada" (pode ser trocado em cada campanha).</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-campo nome="retirada_local" rotulo="Local" :valor="$config->get('retirada_local')" required maxlength="160" />
                <x-campo nome="retirada_horario" rotulo="Dias e horários" :valor="$config->get('retirada_horario')" maxlength="160"
                         placeholder="Terças e quintas, 12h às 13h30" />
            </div>
        </section>

        <button type="submit" class="btn btn-primario">Salvar</button>
    </form>
</x-layouts.admin>
