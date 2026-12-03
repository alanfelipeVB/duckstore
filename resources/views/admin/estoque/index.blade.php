@php use App\Support\Imagens; use App\Models\MovimentacaoEstoque; @endphp

<x-layouts.admin titulo="Estoque">
    <p class="mb-4 text-sm text-zinc-600">
        Produtos de pronta entrega. <strong>Físico</strong> = peças na atlética; <strong>reservado</strong> = em pedidos aguardando pagamento;
        <strong>disponível</strong> = o que a loja pode vender. Movimentações não podem ser apagadas: para corrigir um erro, faça um ajuste de contagem.
    </p>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <label for="busca" class="sr-only">Buscar</label>
        <input id="busca" name="busca" value="{{ $filtros['busca'] ?? '' }}" placeholder="Buscar produto" class="campo w-full sm:w-56">
        <label class="flex items-center gap-2 rounded-lg border border-zinc-300 bg-white px-3 text-sm font-medium">
            <input type="checkbox" name="alerta" value="1" class="accent-vinho-700" @checked($filtros['alerta'] ?? false) onchange="this.form.submit()">
            Só estoque baixo ({{ $totalEmAlerta }})
        </label>
        <button type="submit" class="btn btn-secundario">Filtrar</button>
        @if ($filtrando)
            <a href="{{ route('admin.estoque.index') }}" class="btn btn-secundario">Limpar</a>
        @endif
    </form>

    @if ($produtos->isEmpty())
        <div class="cartao flex flex-col items-center gap-2 p-10 text-center">
            <x-loja.patao :humor="$filtrando ? 'feliz' : 'perdido'" class="size-24" />
            <p class="font-semibold">
                @if ($filtros['alerta'] ?? false)
                    Nenhum produto com estoque baixo
                @elseif ($filtrando)
                    Nenhum produto encontrado
                @else
                    Nenhum produto de pronta entrega ainda
                @endif
            </p>
            @unless ($filtrando)
                <a href="{{ route('admin.produtos.create') }}" class="btn btn-primario mt-2">Cadastrar produto</a>
            @endunless
        </div>
    @endif

    <div class="space-y-6">
        @foreach ($produtos as $produto)
            @php
                $foto = $produto->imagens->first();
                $bolsaLote = "lote{$produto->id}";
                $variacoesAtivas = $produto->variacoes->where('ativo', true);
            @endphp
            <section id="produto-{{ $produto->id }}" class="cartao scroll-mt-4 overflow-hidden">
                <header class="flex flex-wrap items-center gap-3 border-b border-zinc-200 p-4">
                    <div class="size-12 shrink-0 overflow-hidden rounded-lg bg-zinc-100">
                        @if ($foto)
                            <img src="{{ Imagens::url($foto->caminho_miniatura) }}" alt="" class="size-full object-cover">
                        @endif
                    </div>
                    <div class="min-w-0 flex-1">
                        <h2 class="flex flex-wrap items-center gap-2 font-semibold">
                            {{ $produto->nome }}
                            @unless ($produto->ativo)<span class="selo bg-zinc-200 text-zinc-700">Inativo</span>@endunless
                        </h2>
                        <p class="text-sm text-zinc-600">
                            {{ $produto->variacoes->sum('estoque_fisico') }} peça(s) no total · alerta com {{ $produto->limite_alerta_estoque }} ou menos
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('admin.estoque.historico', $produto) }}" class="btn btn-secundario">Histórico</a>
                        <a href="{{ route('admin.produtos.edit', $produto) }}" class="btn btn-secundario">Produto</a>
                    </div>
                </header>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-zinc-50 text-left text-xs tracking-wide text-zinc-500 uppercase">
                            <tr>
                                <th class="px-4 py-2 font-semibold">Variação</th>
                                <th class="px-4 py-2 text-right font-semibold">Físico</th>
                                <th class="px-4 py-2 text-right font-semibold">Reservado</th>
                                <th class="px-4 py-2 text-right font-semibold">Disponível</th>
                                <th class="px-4 py-2"><span class="sr-only">Ações</span></th>
                            </tr>
                        </thead>
                        @foreach ($produto->variacoes as $variacao)
                            @php
                                $bolsa = "variacao{$variacao->id}";
                                $comErro = $errors->getBag($bolsa)->any();
                                $disponivel = $estoque->disponivel($variacao);
                            @endphp
                            <tbody x-data="{ aberto: @js($comErro) }" class="border-t border-zinc-100 {{ $variacao->ativo ? '' : 'bg-zinc-50 text-zinc-500' }}">
                                <tr>
                                    <td class="px-4 py-2">
                                        <span class="flex flex-wrap items-center gap-2 font-medium">
                                            {{ $variacao->descricao() }}
                                            @if (! $variacao->ativo)
                                                <span class="selo bg-zinc-200 text-zinc-700">Inativa</span>
                                            @elseif ($disponivel === 0)
                                                <span class="selo bg-red-100 text-red-800">Esgotado</span>
                                            @elseif ($emAlerta->has($variacao->id))
                                                <span class="selo bg-amber-100 text-amber-900">Baixo</span>
                                            @endif
                                        </span>
                                    </td>
                                    <td class="px-4 py-2 text-right tabular-nums">{{ $variacao->estoque_fisico }}</td>
                                    <td class="px-4 py-2 text-right tabular-nums">{{ $estoque->reservado($variacao) }}</td>
                                    <td class="px-4 py-2 text-right font-semibold tabular-nums">{{ $disponivel }}</td>
                                    <td class="px-4 py-2 text-right">
                                        <button type="button" class="btn btn-secundario whitespace-nowrap" @click="aberto = !aberto" :aria-expanded="aberto"
                                                aria-controls="mov-{{ $variacao->id }}">Movimentar</button>
                                    </td>
                                </tr>
                                <tr id="mov-{{ $variacao->id }}" x-show="aberto" x-cloak>
                                    <td colspan="5" class="bg-vinho-50/60 px-4 py-3">
                                        <form method="POST" action="{{ route('admin.estoque.movimentar', $variacao) }}"
                                              x-data="{ tipo: @js($comErro ? old('tipo', 'entrada') : 'entrada') }" class="flex flex-wrap items-end gap-3">
                                            @csrf
                                            <div>
                                                <label for="tipo-{{ $variacao->id }}" class="rotulo">Tipo</label>
                                                <select id="tipo-{{ $variacao->id }}" name="tipo" x-model="tipo" class="campo w-auto">
                                                    @foreach (MovimentacaoEstoque::MANUAIS as $valor => $rotulo)
                                                        <option value="{{ $valor }}">{{ $rotulo }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div>
                                                <label for="qtd-{{ $variacao->id }}" class="rotulo"
                                                       x-text="tipo === 'ajuste' ? 'Peças contadas' : (tipo === 'perda' ? 'Peças perdidas' : 'Peças que chegaram')">Quantidade</label>
                                                <input id="qtd-{{ $variacao->id }}" name="quantidade" type="number" required max="9999" :min="tipo === 'ajuste' ? 0 : 1"
                                                       value="{{ $comErro ? old('quantidade') : '' }}" class="campo w-28 @if ($errors->getBag($bolsa)->has('quantidade')) campo-erro @endif">
                                            </div>
                                            <div class="min-w-48 flex-1">
                                                <label for="obs-{{ $variacao->id }}" class="rotulo">Observação (opcional)</label>
                                                <input id="obs-{{ $variacao->id }}" name="observacao" maxlength="200" value="{{ $comErro ? old('observacao') : '' }}"
                                                       class="campo" placeholder="Ex.: remessa da malharia, peça manchada…">
                                            </div>
                                            <button type="submit" class="btn btn-primario">Registrar</button>
                                            <p class="w-full text-xs text-zinc-600" x-show="tipo === 'ajuste'">
                                                Informe quantas peças existem de fato. O sistema registra a diferença em relação a {{ $variacao->estoque_fisico }}.
                                            </p>
                                            @if ($comErro)
                                                <ul class="w-full text-sm text-red-700" role="alert">
                                                    @foreach ($errors->getBag($bolsa)->all() as $erro)<li>{{ $erro }}</li>@endforeach
                                                </ul>
                                            @endif
                                        </form>
                                    </td>
                                </tr>
                            </tbody>
                        @endforeach
                    </table>
                </div>

                @if ($variacoesAtivas->isNotEmpty())
                    <details class="border-t border-zinc-200" @if ($errors->getBag($bolsaLote)->any()) open @endif>
                        <summary class="cursor-pointer px-4 py-3 text-sm font-semibold text-vinho-800 hover:bg-zinc-50">Entrada em lote (chegou uma remessa)</summary>
                        <form method="POST" action="{{ route('admin.estoque.lote', $produto) }}" class="space-y-3 px-4 pb-4">
                            @csrf
                            <p class="text-xs text-zinc-600">Preencha só as variações que chegaram. Tudo é registrado de uma vez.</p>
                            <div class="grid gap-3 sm:grid-cols-3 lg:grid-cols-4">
                                @foreach ($variacoesAtivas as $variacao)
                                    <div>
                                        <label for="lote-{{ $variacao->id }}" class="rotulo">{{ $variacao->descricao() }}</label>
                                        <input id="lote-{{ $variacao->id }}" name="quantidades[{{ $variacao->id }}]" type="number" min="0" max="9999" placeholder="0"
                                               value="{{ $errors->getBag($bolsaLote)->any() ? old("quantidades.{$variacao->id}") : '' }}" class="campo">
                                    </div>
                                @endforeach
                            </div>
                            <div>
                                <label for="lote-obs-{{ $produto->id }}" class="rotulo">Observação (opcional)</label>
                                <input id="lote-obs-{{ $produto->id }}" name="observacao" maxlength="200" class="campo" placeholder="Ex.: remessa de dezembro"
                                       value="{{ $errors->getBag($bolsaLote)->any() ? old('observacao') : '' }}">
                            </div>
                            @if ($errors->getBag($bolsaLote)->any())
                                <ul class="text-sm text-red-700" role="alert">
                                    @foreach ($errors->getBag($bolsaLote)->all() as $erro)<li>{{ $erro }}</li>@endforeach
                                </ul>
                            @endif
                            <button type="submit" class="btn btn-primario">Registrar entrada</button>
                        </form>
                    </details>
                @endif
            </section>
        @endforeach
    </div>

    <p class="mt-6 text-xs text-zinc-500">Kits não têm estoque próprio: a disponibilidade de um kit vem das peças que o compõem.</p>
</x-layouts.admin>
