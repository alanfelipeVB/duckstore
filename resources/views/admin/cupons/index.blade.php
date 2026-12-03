@php use App\Support\Dinheiro; @endphp

<x-layouts.admin titulo="Cupons">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-zinc-600">Cupons valem no carrinho e no checkout. Usados em pedidos, só podem ser desativados.</p>
        <a href="{{ route('admin.cupons.create') }}" class="btn btn-primario">Novo cupom</a>
    </div>

    @error('ativo')
        <p class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-900" role="alert">{{ $message }}</p>
    @enderror

    @if ($cupons->isEmpty())
        <div class="cartao flex flex-col items-center gap-2 p-10 text-center">
            <x-loja.patao humor="triste" class="size-24" />
            <p class="font-semibold">Nenhum cupom ainda</p>
            <p class="text-sm text-zinc-600">Crie um cupom para campanhas, parcerias ou para quem é da atlética.</p>
        </div>
    @else
        <div class="cartao overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-zinc-200 text-xs text-zinc-500 uppercase">
                    <tr>
                        <th class="p-3">Código</th>
                        <th class="p-3">Desconto</th>
                        <th class="p-3">Regras</th>
                        <th class="p-3 text-right">Usos</th>
                        <th class="p-3"><span class="sr-only">Ações</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200">
                    @foreach ($cupons as $cupom)
                        @php
                            $situacao = $cupom->situacao();
                            $cor = ['Ativo' => 'bg-emerald-100 text-emerald-800', 'Agendado' => 'bg-sky-100 text-sky-800'][$situacao] ?? 'bg-zinc-200 text-zinc-700';
                            $regras = array_filter([
                                $cupom->inicia_em ? 'de '.$cupom->inicia_em->format('d/m/Y H:i') : null,
                                $cupom->termina_em ? 'até '.$cupom->termina_em->format('d/m/Y H:i') : null,
                                $cupom->valor_minimo_centavos ? 'mínimo '.Dinheiro::formatar($cupom->valor_minimo_centavos) : null,
                                $cupom->produtos_count ? $cupom->produtos_count.' produto(s)' : null,
                                $cupom->emails_count ? $cupom->emails_count.' e-mail(s)' : null,
                                $cupom->limite_por_email ? $cupom->limite_por_email.'× por e-mail' : null,
                            ]);
                        @endphp
                        <tr>
                            <td class="p-3">
                                <p class="flex flex-wrap items-center gap-2 font-mono font-semibold">{{ $cupom->codigo }} <span class="selo {{ $cor }} font-sans">{{ $situacao }}</span></p>
                                @if ($cupom->campanha_promocional)
                                    <p class="text-xs text-zinc-500">{{ $cupom->campanha_promocional }}</p>
                                @endif
                            </td>
                            <td class="p-3 font-semibold whitespace-nowrap">{{ $cupom->rotuloValor() }}</td>
                            <td class="p-3 text-zinc-600">{{ $regras ? implode(' · ', $regras) : 'Sem restrições' }}</td>
                            <td class="p-3 text-right whitespace-nowrap">{{ $uso->ocupados($cupom) }}{{ $cupom->limite_total ? ' / '.$cupom->limite_total : '' }}</td>
                            <td class="p-3">
                                <div class="flex justify-end gap-2">
                                    <a href="{{ route('admin.cupons.edit', $cupom) }}" class="btn btn-secundario">Editar</a>
                                    @unless ($uso->foiUsado($cupom))
                                        <form method="POST" action="{{ route('admin.cupons.destroy', $cupom) }}" onsubmit="return confirm('Excluir o cupom {{ e($cupom->codigo) }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-perigo">Excluir</button>
                                        </form>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.admin>
