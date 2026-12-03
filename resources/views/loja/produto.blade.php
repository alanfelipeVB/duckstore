@php
    use App\Modulos\Catalogo\Vitrine;
    use App\Support\Dinheiro;
    use App\Support\Imagens;
    use Illuminate\Support\Str;

    $encomenda = $produto->ehEncomenda();
    $emBreve = $situacao === Vitrine::EM_BREVE;
    $reservar = $situacao === Vitrine::RESERVAR;
    $encerrada = $situacao === Vitrine::ENCERRADA;
    $campanha = $produto->campanha;
    $esgotado = $situacao === Vitrine::ESGOTADO;
    $medidas = $produto->tabelaMedidas;
    $precoTexto = ($faixa[0] !== $faixa[1] ? 'A partir de ' : '').Dinheiro::formatar($faixa[0]);
    $config = app(App\Modulos\Conteudo\Configuracoes::class);
@endphp

<x-layouts.vitrine :titulo="$produto->nome"
                   :descricao="$precoTexto.($produto->descricao ? ' · '.Str::limit($produto->descricao, 140) : ' · DuckStore, a loja da Atlética de Odontologia.')"
                   :imagem="Imagens::url($capa?->caminho)">
    <div class="mx-auto max-w-6xl px-4 py-6 md:py-10" x-data="produtoLoja(@js($dados))">

        <nav class="mb-4 text-sm text-zinc-500" aria-label="Você está em">
            <a href="{{ route('loja.inicio') }}" class="hover:text-vinho-700">Início</a>
            <span class="mx-1" aria-hidden="true">/</span>
            <a href="{{ route($encomenda ? 'loja.encomendas' : 'loja.pronta-entrega') }}" class="hover:text-vinho-700">{{ $encomenda ? 'Encomendas' : 'Pronta entrega' }}</a>
            <span class="mx-1" aria-hidden="true">/</span>
            <span class="text-zinc-800">{{ $produto->nome }}</span>
        </nav>

        <div class="grid gap-8 md:grid-cols-2 md:gap-12">
            {{-- Galeria (muda conforme a cor escolhida) --}}
            <div>
                <div class="relative aspect-square overflow-hidden rounded-3xl bg-vinho-50">
                    @if ($dados['imagens'])
                        <img :src="fotos[foto]?.grande" src="{{ $dados['imagens'][0]['grande'] }}" alt="{{ $produto->nome }}"
                             width="1400" height="1400" fetchpriority="high" class="size-full object-cover {{ $esgotado ? 'opacity-60 grayscale' : '' }}">
                    @else
                        <div class="grid size-full place-items-center p-12">
                            <x-loja.patao class="w-2/3 {{ $esgotado ? 'opacity-40 grayscale' : '' }}" />
                        </div>
                    @endif
                    <div class="absolute top-4 left-4 flex flex-col items-start gap-1">
                        @if ($emBreve)
                            <span class="selo bg-vinho-700 text-white">Encomenda · em breve</span>
                        @elseif ($esgotado)
                            <span class="selo bg-zinc-800 text-white">Esgotado</span>
                        @endif
                        @if ($produto->eh_kit)
                            <span class="selo bg-white text-vinho-800 shadow-sm">Kit</span>
                        @endif
                    </div>
                </div>
                <div class="mt-3 flex gap-3 overflow-x-auto pb-1" x-show="fotos.length > 1" x-cloak>
                    <template x-for="(imagem, i) in fotos" :key="imagem.grande">
                        <button type="button" @click="foto = i" class="size-20 shrink-0 overflow-hidden rounded-xl bg-vinho-50 ring-2 transition"
                                :class="foto === i ? 'ring-vinho-700' : 'ring-transparent hover:ring-vinho-200'" :aria-label="'Ver foto ' + (i + 1)">
                            <img :src="imagem.mini" alt="" class="size-full object-cover" loading="lazy">
                        </button>
                    </template>
                </div>
            </div>

            {{-- Informações e compra --}}
            <div>
                @if ($produto->categoria?->ativo)
                    <p class="text-sm font-semibold tracking-wide text-vinho-600 uppercase">{{ $produto->categoria->nome }}</p>
                @endif
                <h1 class="titulo mt-1 text-5xl text-zinc-900 sm:text-6xl">{{ $produto->nome }}</h1>

                <p class="mt-4 text-3xl font-bold text-vinho-800">
                    <span x-show="!dados.kit && !variacao && {{ $faixa[0] !== $faixa[1] ? 'true' : 'false' }}" class="text-base font-medium text-zinc-500">a partir de</span>
                    <span x-text="reais(preco)">{{ Dinheiro::formatar($faixa[0]) }}</span>
                </p>

                @if ($produto->eh_kit)
                    <p class="mt-2 text-sm text-zinc-600">
                        Leva: {{ $produto->itensKit->map(fn ($i) => ($i->quantidade > 1 ? $i->quantidade.'× ' : '').$i->componente->nome)->join(' + ') }}
                    </p>
                @endif

                @if ($encomenda && $campanha)
                    {{-- Campanha (RF-LOJ-07) --}}
                    <div class="mt-5 rounded-2xl border border-vinho-200 bg-vinho-50 p-4 text-sm">
                        <p class="font-semibold text-vinho-800">Encomenda · {{ $campanha->nome }}</p>
                        <dl class="mt-2 grid gap-x-4 gap-y-1 sm:grid-cols-2">
                            @if ($emBreve)
                                <div><dt class="inline text-zinc-600">Reservas abrem:</dt> <dd class="inline font-semibold">{{ $campanha->reservas_abrem_em->format('d/m') }} às {{ $campanha->reservas_abrem_em->format('H') }}h{{ $campanha->reservas_abrem_em->format('i') }}</dd></div>
                            @endif
                            <div><dt class="inline text-zinc-600">Reservas até:</dt> <dd class="inline font-semibold">{{ $campanha->data_x->format('d/m') }} às {{ $campanha->data_x->format('H') }}h{{ $campanha->data_x->format('i') }}</dd></div>
                            <div><dt class="inline text-zinc-600">Pagamento até:</dt> <dd class="inline font-semibold">{{ $campanha->data_y->format('d/m') }} às {{ $campanha->data_y->format('H') }}h{{ $campanha->data_y->format('i') }}</dd></div>
                            @if ($campanha->previsao_entrega)
                                <div><dt class="inline text-zinc-600">Previsão de entrega:</dt> <dd class="inline font-semibold">{{ $campanha->previsao_entrega }}</dd></div>
                            @endif
                        </dl>
                        <p class="mt-2 text-zinc-700">
                            @if ($encerrada)
                                As reservas desta campanha já fecharam.
                            @else
                                Reservar não garante a compra: você não paga nada agora. O pagamento abre em {{ $campanha->data_x->format('d/m') }},
                                pelo link que aparece na confirmação da reserva (e que chega por e-mail).
                            @endif
                        </p>
                        <p class="mt-2 text-xs text-zinc-600">Peça sob encomenda não tem troca nem reembolso depois de paga.</p>
                    </div>
                @endif

                {{-- Cor --}}
                <div class="mt-6" x-show="dados.opcoes.cores.length" x-cloak>
                    <p class="text-sm font-semibold text-zinc-800">Cor: <span class="font-normal" x-text="cor"></span></p>
                    <div class="mt-2 flex flex-wrap gap-2" role="radiogroup" aria-label="Cor">
                        <template x-for="opcao in dados.opcoes.cores" :key="opcao.nome">
                            <button type="button" @click="escolherCor(opcao.nome)" role="radio" :aria-checked="cor === opcao.nome" :aria-label="opcao.nome"
                                    class="size-9 rounded-full border border-zinc-300 ring-2 ring-offset-2 transition"
                                    :class="cor === opcao.nome ? 'ring-vinho-700' : 'ring-transparent'" :style="{ background: opcao.hex }"></button>
                        </template>
                    </div>
                </div>

                {{-- Modelo --}}
                <div class="mt-5" x-show="dados.opcoes.modelos.length" x-cloak>
                    <p class="text-sm font-semibold text-zinc-800">Modelo</p>
                    <div class="mt-2 flex flex-wrap gap-2" role="radiogroup" aria-label="Modelo">
                        <template x-for="opcao in dados.opcoes.modelos" :key="opcao">
                            <button type="button" @click="modelo = opcao" role="radio" :aria-checked="modelo === opcao"
                                    class="rounded-lg border px-3 py-2.5 text-sm font-semibold transition"
                                    :class="[modelo === opcao ? 'border-vinho-700 bg-vinho-700 text-white' : 'border-zinc-300 hover:border-vinho-400',
                                             situacaoDe('modelo', opcao) !== 'disponivel' && modelo !== opcao ? 'text-zinc-400 line-through' : '']"
                                    x-text="opcao"></button>
                        </template>
                    </div>
                </div>

                {{-- Tamanho --}}
                <div class="mt-5" x-show="dados.opcoes.tamanhos.length || {{ $medidas ? 'true' : 'false' }}" x-cloak>
                    <div class="flex items-center justify-between">
                        <p class="text-sm font-semibold text-zinc-800" x-show="dados.opcoes.tamanhos.length">Tamanho</p>
                        @if ($medidas)
                            <button type="button" @click="medidas = true" class="text-sm font-semibold text-vinho-700 underline">Tabela de medidas</button>
                        @endif
                    </div>
                    <div class="mt-2 flex flex-wrap gap-2" role="radiogroup" aria-label="Tamanho">
                        <template x-for="opcao in dados.opcoes.tamanhos" :key="opcao">
                            <button type="button" @click="tamanho = opcao" role="radio" :aria-checked="tamanho === opcao"
                                    :disabled="situacaoDe('tamanho', opcao) === 'inexistente'"
                                    class="min-w-12 rounded-lg border px-3 py-2.5 text-sm font-semibold transition disabled:cursor-not-allowed disabled:opacity-40"
                                    :class="[tamanho === opcao ? 'border-vinho-700 bg-vinho-700 text-white' : 'border-zinc-300 hover:border-vinho-400',
                                             situacaoDe('tamanho', opcao) === 'esgotado' && tamanho !== opcao ? 'text-zinc-400 line-through' : '']"
                                    x-text="opcao"></button>
                        </template>
                    </div>
                </div>

                {{-- Peças do kit --}}
                @if ($produto->eh_kit)
                    <div class="mt-6 space-y-3">
                        <p class="text-sm font-semibold text-zinc-800">Escolha cada peça</p>
                        <template x-for="(peca, i) in dados.pecas" :key="i">
                            <div>
                                <label :for="'peca-' + i" class="rotulo" x-text="peca.nome"></label>
                                <select :id="'peca-' + i" x-model="pecas[i]" class="campo"
                                        :class="tentou && pecas[i] === '' ? 'campo-erro' : ''">
                                    <option value="">Escolha…</option>
                                    <template x-for="v in peca.variacoes" :key="v.id">
                                        <option :value="v.id" :disabled="v.situacao === 'esgotado'"
                                                x-text="v.descricao + (v.situacao === 'esgotado' ? ' (esgotado)' : '')"></option>
                                    </template>
                                </select>
                            </div>
                        </template>
                    </div>
                @endif

                {{-- Personalização (encomenda) --}}
                @if ($reservar && $produto->aceitaPersonalizacao() && $produto->camposPersonalizacao->isNotEmpty())
                    <fieldset class="mt-5 space-y-3 rounded-xl bg-zinc-50 p-4">
                        <legend class="sr-only">Personalização</legend>
                        <p class="text-sm font-semibold text-zinc-800">Personalização
                            @if ($produto->acrescimo_personalizacao_centavos > 0)
                                <span class="font-normal text-zinc-600">· acrescenta {{ Dinheiro::formatar($produto->acrescimo_personalizacao_centavos) }} se preenchida</span>
                            @endif
                        </p>
                        <template x-for="campo in dados.campos" :key="campo.id">
                            <div>
                                <label :for="'pers-' + campo.id" class="rotulo">
                                    <span x-text="campo.rotulo"></span><span x-show="!campo.obrigatorio" class="font-normal text-zinc-500"> (opcional)</span>
                                </label>
                                <input :id="'pers-' + campo.id" x-model="personalizacao[campo.id]" class="campo"
                                       :type="campo.tipo === 'numero' ? 'number' : 'text'" :inputmode="campo.tipo === 'numero' ? 'numeric' : null"
                                       :maxlength="campo.max_caracteres" :min="campo.minimo" :max="campo.maximo"
                                       :class="tentou && erroDoCampo(campo) ? 'campo-erro' : ''">
                                <p class="mt-1 text-xs" :class="tentou && erroDoCampo(campo) ? 'text-red-700' : 'text-zinc-500'"
                                   x-text="(tentou && erroDoCampo(campo)) || campo.ajuda || ''"></p>
                            </div>
                        </template>
                    </fieldset>
                @elseif ($emBreve && $produto->aceitaPersonalizacao() && $produto->camposPersonalizacao->isNotEmpty())
                    <div class="mt-5 rounded-xl bg-zinc-50 p-4 text-sm">
                        <p class="font-semibold text-zinc-800">Personalizável</p>
                        <ul class="mt-1 list-disc pl-5 text-zinc-600">
                            @foreach ($produto->camposPersonalizacao as $campo)
                                <li>
                                    {{ $campo->rotulo }}
                                    @if ($campo->tipo === 'texto' && $campo->max_caracteres) (até {{ $campo->max_caracteres }} caracteres) @endif
                                    @if ($campo->tipo === 'numero' && $campo->minimo !== null && $campo->maximo !== null) (de {{ $campo->minimo }} a {{ $campo->maximo }}) @endif
                                </li>
                            @endforeach
                        </ul>
                        @if ($produto->acrescimo_personalizacao_centavos > 0)
                            <p class="mt-1 text-zinc-600">Personalizar acrescenta {{ Dinheiro::formatar($produto->acrescimo_personalizacao_centavos) }}.</p>
                        @endif
                    </div>
                @endif

                <p class="mt-3 min-h-5 text-sm font-medium" aria-live="polite">
                    <span x-show="variacao?.situacao === 'ultimas'" class="text-amber-700">Últimas unidades!</span>
                    <span x-show="tentou && falta" x-text="falta" class="text-red-700"></span>
                </p>

                {{-- Quantidade e botão --}}
                @unless ($emBreve || $encerrada)
                    <div class="mt-3 flex gap-3">
                        <div class="flex items-center rounded-lg border border-zinc-300">
                            <button type="button" @click="quantidade = Math.max(1, quantidade - 1)" class="px-3 py-3 text-lg" aria-label="Diminuir quantidade">−</button>
                            <span class="w-8 text-center font-semibold" x-text="quantidade" aria-live="polite">1</span>
                            <button type="button" @click="quantidade = Math.min(10, quantidade + 1)" class="px-3 py-3 text-lg" aria-label="Aumentar quantidade">+</button>
                        </div>
                        @if ($esgotado)
                            <button type="button" disabled class="btn flex-1 bg-zinc-200 py-3 text-base text-zinc-500">Esgotado</button>
                        @else
                            <button type="button" @click="adicionar()" class="btn btn-primario flex-1 py-3 text-base">{{ $reservar ? 'Adicionar à reserva' : 'Adicionar ao carrinho' }}</button>
                        @endif
                    </div>
                @else
                    <button type="button" disabled class="btn mt-3 w-full bg-zinc-200 py-3 text-base text-zinc-500">{{ $encerrada ? 'Reservas encerradas' : 'Reservas em breve' }}</button>
                @endunless

                <div x-show="mensagem" x-cloak x-transition class="mt-3 flex items-center gap-3 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800" role="status">
                    <x-loja.patao humor="festa" class="size-10 shrink-0" />
                    <span x-text="mensagem"></span>
                    <a href="{{ route('loja.carrinho') }}" class="ml-auto font-semibold whitespace-nowrap underline">Ver carrinho</a>
                </div>

                <div x-show="conflito" x-cloak class="mt-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900" role="alert">
                    <p class="font-semibold" x-text="conflito === 'campanha' ? 'Seu carrinho já tem reservas de outra campanha.' : 'Seu carrinho já tem itens de outro tipo.'"></p>
                    <p class="mt-1" x-text="conflito === 'campanha' ? 'Cada campanha tem datas próprias e é reservada separadamente. Finalize o carrinho atual ou esvazie para adicionar esta peça.' : 'Pronta entrega e encomenda são finalizadas separadamente. Finalize o carrinho atual ou esvazie para adicionar esta peça.'"></p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <a href="{{ route('loja.carrinho') }}" class="btn btn-primario">Ir para o carrinho</a>
                        <button type="button" @click="adicionar(true)" class="btn btn-secundario">Esvaziar e adicionar</button>
                    </div>
                </div>

                <div class="mt-8 space-y-4 border-t border-zinc-200 pt-6 text-sm text-zinc-700">
                    @if ($produto->descricao)
                        <p class="whitespace-pre-line">{{ $produto->descricao }}</p>
                    @endif
                    <p class="flex gap-2">
                        <svg class="size-5 shrink-0 text-vinho-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21Zm0-9a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z" /></svg>
                        <span>
                            Retirada em mãos{{ $config->get('retirada_local') ? ': '.$config->get('retirada_local') : ' na atlética' }}.
                            Não fazemos envio.
                        </span>
                    </p>
                </div>
            </div>
        </div>

        {{-- Tabela de medidas --}}
        @if ($medidas)
            <div x-show="medidas" x-cloak class="fixed inset-0 z-50 grid place-items-end bg-black/50 sm:place-items-center" @keydown.escape.window="medidas = false">
                <div @click.outside="medidas = false" x-show="medidas" x-transition
                     class="max-h-[85vh] w-full overflow-y-auto rounded-t-3xl bg-white p-6 sm:max-w-lg sm:rounded-3xl" role="dialog" aria-modal="true" aria-labelledby="titulo-medidas">
                    <div class="flex items-center justify-between">
                        <h2 id="titulo-medidas" class="titulo text-3xl text-vinho-800">Tabela de medidas</h2>
                        <button type="button" @click="medidas = false" class="rounded-md p-1 text-2xl leading-none text-zinc-500" aria-label="Fechar">×</button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="mt-4 w-full text-sm">
                            <thead>
                                <tr class="border-b border-zinc-200 text-left text-zinc-500">
                                    <th class="py-2 pr-3 font-semibold">Tamanho</th>
                                    @foreach ($medidas->colunas as $coluna)
                                        <th class="py-2 pr-3 font-semibold">{{ $coluna }} (cm)</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($medidas->linhas as $linha)
                                    <tr class="border-b border-zinc-100">
                                        <td class="py-2 pr-3 font-semibold">{{ $linha['tamanho'] }}</td>
                                        @foreach ($linha['valores'] as $valor)
                                            <td class="py-2 pr-3">{{ $valor }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($medidas->observacao)
                        <p class="mt-3 text-xs text-zinc-500">{{ $medidas->observacao }}</p>
                    @endif
                </div>
            </div>
        @endif
    </div>

    {{-- Outras peças --}}
    @if ($relacionados->isNotEmpty())
        <section class="bg-zinc-50">
            <div class="mx-auto max-w-6xl px-4 py-10">
                <h2 class="titulo text-3xl text-zinc-900 sm:text-4xl">Você também pode gostar</h2>
                <div class="mt-5 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">
                    @foreach ($relacionados as $relacionado)
                        <x-loja.cartao-produto :produto="$relacionado" />
                    @endforeach
                </div>
            </div>
        </section>
    @endif
</x-layouts.vitrine>
