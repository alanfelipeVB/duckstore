@php
    use App\Modulos\Catalogo\Vitrine;
    $encomenda = $tipo === 'encomenda';
    $rota = $encomenda ? 'loja.encomendas' : 'loja.pronta-entrega';
    $titulo = $filtros['kits'] ? 'Kits' : ($encomenda ? 'Encomendas' : 'Pronta entrega');
    // Link que troca um filtro mantendo os outros.
    $com = fn (array $mudancas) => route($rota, array_filter([...$filtros, ...$mudancas]));
@endphp

<x-layouts.vitrine :titulo="$titulo"
                   :descricao="$encomenda ? 'Peças sob encomenda da Atlética de Odontologia: reserve na campanha e pague depois.' : 'Peças de pronta entrega da Atlética de Odontologia, para retirar em mãos.'">
    <div class="pegadas bg-vinho-700 text-white">
        <div class="mx-auto max-w-6xl px-4 py-8">
            <h1 class="titulo text-5xl sm:text-6xl">{{ $titulo }}</h1>
            <p class="mt-1 max-w-2xl text-white/85">
                @if ($encomenda)
                    Feito sob encomenda: você reserva na campanha sem pagar nada na hora, paga pelo link da reserva depois que as reservas fecham e retira quando ficar pronto.
                @else
                    Peças prontas: compre, pague na hora e retire em mãos na atlética.
                @endif
            </p>
        </div>
    </div>

    <div class="mx-auto max-w-6xl px-4 py-6">
        {{-- Categorias (e kits) --}}
        @if ($categorias->isNotEmpty() || $temKits)
            <nav class="-mx-4 mb-4 flex gap-2 overflow-x-auto px-4 pb-1" aria-label="Categorias">
                <a href="{{ $com(['categoria' => null, 'kits' => null]) }}"
                   class="selo shrink-0 px-3 py-1.5 text-sm {{ ! ($filtros['categoria'] ?? null) && ! $filtros['kits'] ? 'bg-vinho-700 text-white' : 'bg-zinc-100 text-zinc-700 hover:bg-zinc-200' }}">Tudo</a>
                @foreach ($categorias as $categoria)
                    @php $ativa = ($filtros['categoria'] ?? null) === $categoria->slug; @endphp
                    <a href="{{ $com(['categoria' => $categoria->slug, 'kits' => null]) }}" @if ($ativa) aria-current="page" @endif
                       class="selo shrink-0 px-3 py-1.5 text-sm {{ $ativa ? 'bg-vinho-700 text-white' : 'bg-zinc-100 text-zinc-700 hover:bg-zinc-200' }}">{{ $categoria->nome }}</a>
                @endforeach
                @if ($temKits)
                    <a href="{{ $com(['kits' => 1, 'categoria' => null]) }}" @if ($filtros['kits']) aria-current="page" @endif
                       class="selo shrink-0 px-3 py-1.5 text-sm {{ $filtros['kits'] ? 'bg-vinho-700 text-white' : 'bg-zinc-100 text-zinc-700 hover:bg-zinc-200' }}">Kits</a>
                @endif
            </nav>
        @endif

        {{-- Busca, tamanho e ordem --}}
        <form method="GET" class="flex flex-wrap gap-2">
            @if ($filtros['categoria'] ?? null)<input type="hidden" name="categoria" value="{{ $filtros['categoria'] }}">@endif
            @if ($filtros['kits'])<input type="hidden" name="kits" value="1">@endif
            <label for="busca" class="sr-only">Buscar</label>
            <input id="busca" name="busca" type="search" value="{{ $filtros['busca'] ?? '' }}" placeholder="Buscar peça" class="campo min-w-0 flex-1 sm:max-w-xs">
            @if ($tamanhos)
                <label for="tamanho" class="sr-only">Tamanho</label>
                <select id="tamanho" name="tamanho" class="campo w-auto" onchange="this.form.submit()">
                    <option value="">Todos os tamanhos</option>
                    @foreach ($tamanhos as $tamanho)
                        <option value="{{ $tamanho }}" @selected(mb_strtolower($filtros['tamanho'] ?? '') === mb_strtolower($tamanho))>{{ $tamanho }}</option>
                    @endforeach
                </select>
            @endif
            <label for="ordem" class="sr-only">Ordenar</label>
            <select id="ordem" name="ordem" class="campo w-auto" onchange="this.form.submit()">
                @foreach (Vitrine::ORDENS as $valor => $rotulo)
                    <option value="{{ $valor }}" @selected(($filtros['ordem'] ?? 'padrao') === $valor)>{{ $rotulo }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-secundario">Buscar</button>
        </form>

        <p class="mt-4 text-sm text-zinc-500" aria-live="polite">
            {{ $produtos->count() }} {{ $produtos->count() === 1 ? 'peça' : 'peças' }}
            @if ($filtrando)
                · <a href="{{ route($rota) }}" class="font-semibold text-vinho-700 hover:underline">limpar filtros</a>
            @endif
        </p>

        @if ($produtos->isEmpty())
            <div class="flex flex-col items-center gap-3 py-14 text-center">
                <x-loja.patao :humor="$filtrando ? 'perdido' : 'triste'" class="size-32" />
                <p class="titulo text-3xl text-vinho-800">{{ $filtrando ? 'Nada por aqui' : ($encomenda ? 'Nenhuma encomenda por enquanto' : 'Prateleira vazia') }}</p>
                <p class="max-w-md text-sm text-zinc-600">
                    {{ $filtrando ? 'O Patão não achou peças com esses filtros. Tente outro tamanho ou limpe a busca.' : 'Volte em breve: novidades chegam sempre.' }}
                </p>
                @if ($filtrando)
                    <a href="{{ route($rota) }}" class="btn btn-primario mt-2">Ver tudo</a>
                @endif
            </div>
        @elseif ($encomenda)
            {{-- Encomendas agrupadas por campanha (RF-LOJ-02) --}}
            @foreach ($produtos->groupBy('campanha_id') as $daCampanha)
                @php $campanha = $daCampanha->first()->campanha; @endphp
                <section id="campanha-{{ $campanha->slug }}" class="mt-6 scroll-mt-20">
                    <div class="rounded-2xl bg-vinho-50 p-4">
                        <h2 class="titulo text-3xl text-vinho-900">{{ $campanha->nome }}</h2>
                        <p class="text-sm text-zinc-700">
                            @if ($campanha->reservasAbertas())
                                Reservas abertas até <strong>{{ $campanha->data_x->format('d/m') }} às {{ $campanha->data_x->format('H') }}h{{ $campanha->data_x->format('i') }}</strong>
                            @elseif ($campanha->reservasAindaNaoAbriram())
                                Reservas abrem em <strong>{{ $campanha->reservas_abrem_em->format('d/m') }} às {{ $campanha->reservas_abrem_em->format('H') }}h{{ $campanha->reservas_abrem_em->format('i') }}</strong>
                            @else
                                Reservas encerradas
                            @endif
                            · pagamento até {{ $campanha->data_y->format('d/m') }}
                            @if ($campanha->previsao_entrega) · previsão de entrega: {{ $campanha->previsao_entrega }} @endif
                        </p>
                        @if ($campanha->descricao)
                            <p class="mt-1 text-sm whitespace-pre-line text-zinc-600">{{ $campanha->descricao }}</p>
                        @endif
                    </div>
                    <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">
                        @foreach ($daCampanha as $produto)
                            <x-loja.cartao-produto :produto="$produto" :carregar-ja="$loop->parent->first && $loop->index < 4" />
                        @endforeach
                    </div>
                </section>
            @endforeach
        @else
            <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">
                @foreach ($produtos as $produto)
                    <x-loja.cartao-produto :produto="$produto" :carregar-ja="$loop->index < 4" />
                @endforeach
            </div>
        @endif
    </div>
</x-layouts.vitrine>
