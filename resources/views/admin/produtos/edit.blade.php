@php
    use App\Models\CampoPersonalizacao;
    use App\Support\Dinheiro;
    use App\Support\Imagens;
    $opcoes = $produto->opcoes_variacao ?? [];
    $cores = $opcoes['cores'] ?? [];
    $pendencias = $produto->pendencias();
    $secoes = array_filter([
        'dados' => 'Dados',
        'variacoes' => $produto->eh_kit ? null : 'Variações',
        'kit' => $produto->eh_kit ? 'Peças do kit' : null,
        'fotos' => 'Fotos',
        'personalizacao' => $produto->aceitaPersonalizacao() ? 'Personalização' : null,
    ]);
@endphp

<x-layouts.admin :titulo="$produto->nome">
    <div class="-mt-4 mb-6 flex flex-wrap items-center gap-2 text-sm">
        <span class="selo {{ $produto->ehEncomenda() ? 'bg-vinho-100 text-vinho-800' : 'bg-emerald-100 text-emerald-800' }}">{{ $produto->rotuloTipo() }}</span>
        @if ($produto->eh_kit)<span class="selo bg-sky-100 text-sky-800">Kit</span>@endif
        <span class="selo {{ $produto->ativo ? 'bg-emerald-100 text-emerald-800' : 'bg-zinc-200 text-zinc-700' }}">{{ $produto->ativo ? 'Ativo' : 'Inativo' }}</span>
        <a href="{{ route('admin.produtos.index') }}" class="ml-auto font-semibold text-vinho-700 hover:underline">← Todos os produtos</a>
    </div>

    @if ($pendencias)
        <div class="mb-6 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <span class="font-semibold">Ainda falta:</span> {{ implode(', ', $pendencias) }}.
            @if ($produto->ehEncomenda() && ! $produto->campanha_id)
                <span class="block text-xs">Produtos de encomenda só aparecem na loja dentro de uma campanha (as campanhas chegam numa próxima etapa).</span>
            @endif
        </div>
    @endif

    <nav class="sticky top-14 z-10 -mx-4 mb-6 flex gap-1 overflow-x-auto bg-zinc-100/95 px-4 py-2 backdrop-blur lg:top-0" aria-label="Seções do produto">
        @foreach ($secoes as $ancora => $rotulo)
            <a href="#{{ $ancora }}" class="rounded-full bg-white px-3 py-1.5 text-sm font-semibold whitespace-nowrap text-zinc-700 ring-1 ring-zinc-200 hover:text-vinho-800">{{ $rotulo }}</a>
        @endforeach
    </nav>

    <div class="space-y-8">
        {{-- Dados --}}
        <section id="dados" class="scroll-mt-28">
            <form method="POST" action="{{ route('admin.produtos.update', $produto) }}" class="cartao space-y-5 p-6">
                @csrf
                @method('PUT')
                <h2 class="text-lg font-semibold">Dados</h2>
                @include('admin.produtos._dados')
                <button type="submit" class="btn btn-primario">Salvar dados</button>
            </form>
        </section>

        {{-- Variações --}}
        @unless ($produto->eh_kit)
            <section id="variacoes" class="scroll-mt-28 space-y-4">
                <form method="POST" action="{{ route('admin.produtos.variacoes.gerar', $produto) }}" class="cartao space-y-4 p-6"
                      x-data="{ cores: @js(old('cores', $cores ?: [])) }">
                    @csrf
                    <div>
                        <h2 class="text-lg font-semibold">Variações</h2>
                        <p class="text-sm text-zinc-600">Informe as opções e clique em "Gerar combinações". Combinações que já existem mantêm preço e situação.</p>
                    </div>
                    @if ($errors->variacoes->any())
                        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900" role="alert">{{ $errors->variacoes->first() }}</div>
                    @endif
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="campo-tamanhos" class="rotulo">Tamanhos</label>
                            <input id="campo-tamanhos" name="tamanhos" class="campo" maxlength="300" placeholder="PP, P, M, G, GG"
                                   value="{{ old('tamanhos', implode(', ', $opcoes['tamanhos'] ?? [])) }}">
                            <p class="mt-1 text-xs text-zinc-500">Separados por vírgula, na ordem em que devem aparecer.</p>
                        </div>
                        <div>
                            <label for="campo-modelos" class="rotulo">Modelos (opcional)</label>
                            <input id="campo-modelos" name="modelos" class="campo" maxlength="300" placeholder="Tradicional, Babylook"
                                   value="{{ old('modelos', implode(', ', $opcoes['modelos'] ?? [])) }}">
                        </div>
                    </div>
                    <div>
                        <p class="rotulo">Cores (opcional)</p>
                        <div class="space-y-2">
                            <template x-for="(cor, i) in cores" :key="i">
                                <div class="flex items-center gap-2">
                                    <input type="color" :name="`cores[${i}][hex]`" x-model="cor.hex" class="h-10 w-12 cursor-pointer rounded-lg border border-zinc-300 bg-white p-1" aria-label="Amostra da cor">
                                    <input :name="`cores[${i}][nome]`" x-model="cor.nome" maxlength="40" class="campo max-w-xs" placeholder="Nome da cor" aria-label="Nome da cor">
                                    <button type="button" @click="cores.splice(i, 1)" class="text-sm font-semibold text-red-700 hover:underline">Remover</button>
                                </div>
                            </template>
                        </div>
                        <button type="button" @click="cores.push({ nome: '', hex: '#741f35' })" class="btn btn-secundario mt-2">+ Cor</button>
                    </div>
                    <button type="submit" class="btn btn-primario"
                            onclick="return confirm('Gerar as combinações? Combinações que saírem das listas serão removidas (ou desativadas, se tiverem estoque ou histórico).')">Gerar combinações</button>
                </form>

                <form method="POST" action="{{ route('admin.produtos.variacoes.atualizar', $produto) }}" class="cartao overflow-hidden">
                    @csrf
                    @method('PUT')
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-zinc-50 text-left text-zinc-600">
                                <tr>
                                    <th class="px-4 py-2 font-semibold">Variação</th>
                                    @unless ($produto->ehEncomenda())
                                        <th class="px-4 py-2 font-semibold">Estoque</th>
                                    @endunless
                                    <th class="px-4 py-2 font-semibold">Preço próprio</th>
                                    <th class="px-4 py-2 text-center font-semibold">Ativa</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-100">
                                @foreach ($produto->variacoes as $variacao)
                                    @php $hex = collect($cores)->firstWhere('nome', $variacao->cor)['hex'] ?? null; @endphp
                                    <tr class="{{ $variacao->ativo ? '' : 'bg-zinc-50 text-zinc-500' }}">
                                        <td class="px-4 py-2">
                                            <span class="flex items-center gap-2 font-medium">
                                                @if ($hex)<span class="size-3.5 rounded-full border border-zinc-300" style="background: {{ $hex }}"></span>@endif
                                                {{ $variacao->descricao() }}
                                            </span>
                                        </td>
                                        @unless ($produto->ehEncomenda())
                                            <td class="px-4 py-2 tabular-nums">{{ $variacao->estoque_fisico }}</td>
                                        @endunless
                                        <td class="px-4 py-2">
                                            <label for="preco-{{ $variacao->id }}" class="sr-only">Preço próprio de {{ $variacao->descricao() }}</label>
                                            <input id="preco-{{ $variacao->id }}" name="variacoes[{{ $variacao->id }}][preco]" inputmode="decimal"
                                                   value="{{ old("variacoes.{$variacao->id}.preco", Dinheiro::paraCampo($variacao->preco_centavos)) }}"
                                                   placeholder="{{ Dinheiro::paraCampo($produto->preco_centavos) }}" class="campo w-28 @error("variacoes.{$variacao->id}.preco", 'variacoes') campo-erro @enderror">
                                        </td>
                                        <td class="px-4 py-2 text-center">
                                            <input type="hidden" name="variacoes[{{ $variacao->id }}][ativo]" value="0">
                                            <input type="checkbox" name="variacoes[{{ $variacao->id }}][ativo]" value="1" class="size-4 accent-vinho-700"
                                                   @checked($variacao->ativo) aria-label="{{ $variacao->descricao() }} ativa">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200 p-4">
                        <p class="text-xs text-zinc-500">
                            Preço vazio = preço do produto ({{ Dinheiro::formatar($produto->preco_centavos) }}).
                            @unless ($produto->ehEncomenda()) A quantidade muda na tela <a href="{{ route('admin.estoque.index', ['busca' => $produto->nome]) }}" class="font-semibold text-vinho-700 underline">Estoque</a>. @endunless
                        </p>
                        <button type="submit" class="btn btn-primario">Salvar variações</button>
                    </div>
                </form>
            </section>
        @endunless

        {{-- Peças do kit --}}
        @if ($produto->eh_kit)
            <section id="kit" class="scroll-mt-28">
                <form method="POST" action="{{ route('admin.produtos.kit', $produto) }}" class="cartao space-y-4 p-6"
                      x-data="{ itens: @js(old('itens', $produto->itensKit->map(fn ($i) => ['componente_produto_id' => $i->componente_produto_id, 'quantidade' => $i->quantidade])->values())) }">
                    @csrf
                    @method('PUT')
                    <div>
                        <h2 class="text-lg font-semibold">Peças do kit</h2>
                        <p class="text-sm text-zinc-600">Só produtos {{ $produto->ehEncomenda() ? 'de encomenda' : 'de pronta entrega' }}. Na compra, o cliente escolhe o tamanho e a cor de cada peça.</p>
                    </div>
                    @if ($errors->kit->any())
                        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900" role="alert">{{ $errors->kit->first() }}</div>
                    @endif
                    @if ($componentesPossiveis->isEmpty())
                        <p class="text-sm text-zinc-600">Cadastre primeiro os produtos que vão compor o kit.</p>
                    @else
                        <div class="space-y-2">
                            <template x-for="(item, i) in itens" :key="i">
                                <div class="flex flex-wrap items-center gap-2">
                                    <select :name="`itens[${i}][componente_produto_id]`" x-model="item.componente_produto_id" required class="campo max-w-sm" aria-label="Peça">
                                        <option value="">Escolha a peça…</option>
                                        @foreach ($componentesPossiveis as $id => $nome)
                                            <option value="{{ $id }}">{{ $nome }}</option>
                                        @endforeach
                                    </select>
                                    <input type="number" :name="`itens[${i}][quantidade]`" x-model="item.quantidade" min="1" max="10" required class="campo w-20" aria-label="Quantidade">
                                    <button type="button" @click="itens.splice(i, 1)" class="text-sm font-semibold text-red-700 hover:underline">Remover</button>
                                </div>
                            </template>
                        </div>
                        <button type="button" @click="itens.push({ componente_produto_id: '', quantidade: 1 })" class="btn btn-secundario">+ Peça</button>
                    @endif
                    <div><button type="submit" class="btn btn-primario">Salvar peças</button></div>
                </form>
            </section>
        @endif

        {{-- Fotos --}}
        <section id="fotos" class="scroll-mt-28">
            <div class="cartao space-y-4 p-6">
                <div>
                    <h2 class="text-lg font-semibold">Fotos</h2>
                    <p class="text-sm text-zinc-600">A primeira foto é a capa. Fotos ligadas a uma cor aparecem quando o cliente escolhe essa cor.</p>
                </div>

                <form method="POST" action="{{ route('admin.produtos.fotos.store', $produto) }}" enctype="multipart/form-data"
                      class="flex flex-col gap-3 rounded-xl border border-dashed border-zinc-300 p-4 sm:flex-row sm:items-end">
                    @csrf
                    <div class="flex-1">
                        <label for="campo-fotos" class="rotulo">Enviar fotos</label>
                        <input id="campo-fotos" type="file" name="fotos[]" multiple required accept="image/png,image/jpeg,image/webp"
                               class="block w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-vinho-50 file:px-3 file:py-2 file:font-semibold file:text-vinho-800">
                        <p class="mt-1 text-xs text-zinc-500">Até 12 de uma vez, JPG, PNG ou WebP até 8 MB cada. Fotos quadradas ficam melhores.</p>
                    </div>
                    @if ($cores)
                        <div>
                            <label for="campo-cor-fotos" class="rotulo">Cor</label>
                            <select id="campo-cor-fotos" name="cor" class="campo">
                                <option value="">Todas as cores</option>
                                @foreach ($cores as $cor)
                                    <option value="{{ $cor['nome'] }}">{{ $cor['nome'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <button type="submit" class="btn btn-primario">Enviar</button>
                </form>
                @if ($errors->fotos->any())
                    <p class="text-sm text-red-700">{{ $errors->fotos->first() }}</p>
                @endif

                @if ($produto->imagens->isEmpty())
                    <p class="text-sm text-zinc-500">Nenhuma foto ainda.</p>
                @else
                    <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        @foreach ($produto->imagens as $imagem)
                            <li class="overflow-hidden rounded-xl border border-zinc-200">
                                <div class="relative aspect-square bg-zinc-100">
                                    <img src="{{ Imagens::url($imagem->caminho_miniatura) }}" alt="Foto {{ $loop->iteration }}" class="size-full object-cover" loading="lazy">
                                    @if ($loop->first)<span class="selo absolute top-2 left-2 bg-vinho-700 text-white">Capa</span>@endif
                                </div>
                                <div class="space-y-2 p-2">
                                    <div class="flex items-center">
                                        @foreach (['cima' => ['←', 'Mover para antes', $loop->first], 'baixo' => ['→', 'Mover para depois', $loop->last]] as $direcao => [$seta, $rotulo, $desabilitado])
                                            <form method="POST" action="{{ route('admin.produtos.fotos.mover', [$produto, $imagem]) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="direcao" value="{{ $direcao }}">
                                                <button type="submit" @disabled($desabilitado) aria-label="{{ $rotulo }}"
                                                        class="rounded px-2 py-1 text-zinc-600 hover:bg-zinc-100 disabled:opacity-25">{{ $seta }}</button>
                                            </form>
                                        @endforeach
                                        <form method="POST" action="{{ route('admin.produtos.fotos.destroy', [$produto, $imagem]) }}" class="ml-auto" onsubmit="return confirm('Excluir esta foto?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rounded px-2 py-1 text-sm font-semibold text-red-700 hover:bg-red-50">Excluir</button>
                                        </form>
                                    </div>
                                    @if ($cores)
                                        <form method="POST" action="{{ route('admin.produtos.fotos.update', [$produto, $imagem]) }}">
                                            @csrf
                                            @method('PATCH')
                                            <label for="cor-foto-{{ $imagem->id }}" class="sr-only">Cor da foto</label>
                                            <select id="cor-foto-{{ $imagem->id }}" name="cor" onchange="this.form.submit()" class="w-full rounded-md border border-zinc-200 bg-white px-2 py-1.5 text-sm">
                                                <option value="">Todas as cores</option>
                                                @foreach ($cores as $cor)
                                                    <option value="{{ $cor['nome'] }}" @selected($imagem->cor === $cor['nome'])>{{ $cor['nome'] }}</option>
                                                @endforeach
                                            </select>
                                        </form>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>

        {{-- Personalização --}}
        @if ($produto->aceitaPersonalizacao())
            <section id="personalizacao" class="scroll-mt-28">
                <form method="POST" action="{{ route('admin.produtos.personalizacao', $produto) }}" class="cartao space-y-4 p-6"
                      x-data="{ campos: @js(old('campos', $produto->camposPersonalizacao->map(fn ($c) => $c->only(['id', 'rotulo', 'tipo', 'max_caracteres', 'minimo', 'maximo', 'ajuda', 'obrigatorio']))->values())) }">
                    @csrf
                    @method('PUT')
                    <div>
                        <h2 class="text-lg font-semibold">Personalização</h2>
                        <p class="text-sm text-zinc-600">Campos que o cliente preenche ao reservar (ex.: nome bordado, número da camisa).</p>
                    </div>
                    @if ($errors->personalizacao->any())
                        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900" role="alert">{{ $errors->personalizacao->first() }}</div>
                    @endif

                    <div class="max-w-xs">
                        <label for="campo-acrescimo" class="rotulo">Acréscimo no preço por personalizar</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-zinc-500">R$</span>
                            <input id="campo-acrescimo" name="acrescimo" inputmode="decimal" placeholder="0,00" class="campo pl-10"
                                   value="{{ old('acrescimo', $produto->acrescimo_personalizacao_centavos ? Dinheiro::paraCampo($produto->acrescimo_personalizacao_centavos) : '') }}">
                        </div>
                        <p class="mt-1 text-xs text-zinc-500">Cobrado quando o cliente preenche a personalização. Vazio = sem acréscimo.</p>
                    </div>

                    <div class="space-y-3">
                        <template x-for="(campo, i) in campos" :key="i">
                            <div class="grid gap-3 rounded-xl border border-zinc-200 p-4 sm:grid-cols-6">
                                <input type="hidden" :name="`campos[${i}][id]`" :value="campo.id ?? ''">
                                <div class="sm:col-span-3">
                                    <label class="rotulo" :for="`rotulo-${i}`">Nome do campo</label>
                                    <input :id="`rotulo-${i}`" :name="`campos[${i}][rotulo]`" x-model="campo.rotulo" required maxlength="80" class="campo" placeholder="Nome bordado no peito">
                                </div>
                                <div class="sm:col-span-1">
                                    <label class="rotulo" :for="`tipo-${i}`">Tipo</label>
                                    <select :id="`tipo-${i}`" :name="`campos[${i}][tipo]`" x-model="campo.tipo" class="campo">
                                        @foreach (CampoPersonalizacao::TIPOS as $valor => $rotulo)
                                            <option value="{{ $valor }}">{{ $rotulo }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="sm:col-span-2" x-show="campo.tipo === 'texto'">
                                    <label class="rotulo" :for="`max-${i}`">Máx. de caracteres</label>
                                    <input :id="`max-${i}`" type="number" min="1" max="200" :name="`campos[${i}][max_caracteres]`" x-model="campo.max_caracteres" class="campo" placeholder="20">
                                </div>
                                <div class="grid grid-cols-2 gap-2 sm:col-span-2" x-show="campo.tipo === 'numero'">
                                    <div>
                                        <label class="rotulo" :for="`min-${i}`">Mínimo</label>
                                        <input :id="`min-${i}`" type="number" :name="`campos[${i}][minimo]`" x-model="campo.minimo" class="campo" placeholder="0">
                                    </div>
                                    <div>
                                        <label class="rotulo" :for="`maxn-${i}`">Máximo</label>
                                        <input :id="`maxn-${i}`" type="number" :name="`campos[${i}][maximo]`" x-model="campo.maximo" class="campo" placeholder="99">
                                    </div>
                                </div>
                                <div class="sm:col-span-4">
                                    <label class="rotulo" :for="`ajuda-${i}`">Dica para o cliente (opcional)</label>
                                    <input :id="`ajuda-${i}`" :name="`campos[${i}][ajuda]`" x-model="campo.ajuda" maxlength="120" class="campo" placeholder="Como deve aparecer no bordado">
                                </div>
                                <div class="flex items-end justify-between gap-2 sm:col-span-2">
                                    <label class="flex items-center gap-2 pb-2 text-sm font-medium">
                                        <input type="hidden" :name="`campos[${i}][obrigatorio]`" value="0">
                                        <input type="checkbox" :name="`campos[${i}][obrigatorio]`" value="1" x-model="campo.obrigatorio" class="accent-vinho-700"> Obrigatório
                                    </label>
                                    <button type="button" @click="campos.splice(i, 1)" class="pb-2 text-sm font-semibold text-red-700 hover:underline">Remover</button>
                                </div>
                            </div>
                        </template>
                    </div>
                    <button type="button" x-show="campos.length < 10" @click="campos.push({ id: null, rotulo: '', tipo: 'texto', max_caracteres: 20, minimo: null, maximo: null, ajuda: '', obrigatorio: true })"
                            class="btn btn-secundario">+ Campo</button>
                    <div><button type="submit" class="btn btn-primario">Salvar personalização</button></div>
                </form>
            </section>
        @endif

        {{-- Excluir --}}
        <section class="cartao flex flex-col gap-3 border-red-200 p-6 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="font-semibold">Excluir {{ $produto->eh_kit ? 'kit' : 'produto' }}</h2>
                <p class="text-sm text-zinc-600">
                    @if ($kitsQueUsam->isNotEmpty())
                        Este produto é peça de: {{ $kitsQueUsam->pluck('nome')->implode(', ') }}. Tire-o desses kits antes de excluir.
                    @else
                        Some do painel e da loja. Pedidos já feitos continuam com o nome e o preço da época.
                    @endif
                </p>
            </div>
            @if ($kitsQueUsam->isEmpty())
                <form method="POST" action="{{ route('admin.produtos.destroy', $produto) }}" onsubmit="return confirm('Excluir {{ e($produto->nome) }}?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-perigo">Excluir</button>
                </form>
            @endif
        </section>
    </div>
</x-layouts.admin>
