@php use App\Support\Imagens; @endphp

<x-layouts.admin titulo="Banners">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-zinc-600">Os banners no ar aparecem no carrossel da página inicial, nesta ordem.</p>
        <a href="{{ route('admin.banners.create') }}" class="btn btn-primario">Novo banner</a>
    </div>

    @if ($banners->isEmpty())
        <div class="cartao flex flex-col items-center gap-2 p-10 text-center">
            <x-loja.patao humor="triste" class="size-24" />
            <p class="font-semibold">Nenhum banner ainda</p>
            <p class="text-sm text-zinc-600">Sem banners, a página inicial mostra só o destaque da campanha e as vitrines.</p>
        </div>
    @else
        <ul class="cartao divide-y divide-zinc-200">
            @foreach ($banners as $banner)
                @php
                    $situacao = $banner->situacao();
                    $cor = ['No ar' => 'bg-emerald-100 text-emerald-800', 'Agendado' => 'bg-sky-100 text-sky-800'][$situacao] ?? 'bg-zinc-200 text-zinc-700';
                @endphp
                <li class="flex items-center gap-3 p-3 sm:gap-4 sm:p-4">
                    <x-admin.mover :acao="route('admin.banners.mover', $banner)" :primeiro="$loop->first" :ultimo="$loop->last" :nome="$banner->titulo" />
                    <img src="{{ Imagens::url($banner->imagem_desktop) }}" alt="" class="aspect-video w-24 shrink-0 rounded-md object-cover sm:w-40">
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-2 font-semibold">
                            {{ $banner->titulo }} <span class="selo {{ $cor }}">{{ $situacao }}</span>
                        </p>
                        <p class="text-sm text-zinc-600">
                            @if ($banner->inicia_em || $banner->termina_em)
                                {{ $banner->inicia_em ? 'De '.$banner->inicia_em->format('d/m/Y H:i') : 'Desde já' }}
                                {{ $banner->termina_em ? 'até '.$banner->termina_em->format('d/m/Y H:i') : 'sem data para sair' }}
                            @else
                                Sem agendamento
                            @endif
                        </p>
                        <p class="text-xs text-zinc-500">{{ $banner->imagem_mobile ? 'Com imagem própria para celular' : 'Celular usa a imagem do computador' }}</p>
                    </div>
                    <div class="flex shrink-0 flex-col gap-2 sm:flex-row">
                        <a href="{{ route('admin.banners.edit', $banner) }}" class="btn btn-secundario">Editar</a>
                        <form method="POST" action="{{ route('admin.banners.destroy', $banner) }}" onsubmit="return confirm('Excluir o banner {{ e($banner->titulo) }}?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-perigo w-full">Excluir</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.admin>
