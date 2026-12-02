@php
    use App\Support\Imagens;
    $novo = ! $banner->exists;
@endphp

<x-layouts.admin :titulo="$novo ? 'Novo banner' : 'Editar banner'">
    <form method="POST" enctype="multipart/form-data" class="cartao max-w-3xl space-y-5 p-6"
          action="{{ $novo ? route('admin.banners.store') : route('admin.banners.update', $banner) }}">
        @csrf
        @unless ($novo)
            @method('PUT')
        @endunless

        <x-campo nome="titulo" rotulo="Título" :valor="$banner->titulo" required maxlength="120"
                 ajuda="Usado como descrição da imagem para leitores de tela e na lista do painel." />

        <x-admin.imagem nome="imagem_desktop" rotulo="Imagem para computador" :atual="Imagens::url($banner->imagem_desktop)" :obrigatorio="$novo"
                        ajuda="Formato largo, sugerido 1920 × 700 px. JPG, PNG ou WebP até 8 MB." />

        <x-admin.imagem nome="imagem_mobile" rotulo="Imagem para celular (opcional)" :atual="Imagens::url($banner->imagem_mobile)"
                        proporcao="aspect-[4/5]" remover="remover_imagem_mobile"
                        ajuda="Formato em pé, sugerido 900 × 1100 px. Sem ela, o celular mostra a imagem do computador." />

        <x-campo nome="link" rotulo="Link ao clicar (opcional)" :valor="$banner->link" maxlength="255"
                 placeholder="/encomendas ou https://instagram.com/..." />

        <div class="grid gap-4 sm:grid-cols-2">
            <x-campo nome="inicia_em" rotulo="Entra no ar em (opcional)" tipo="datetime-local" :valor="$banner->inicia_em?->format('Y-m-d\TH:i')" />
            <x-campo nome="termina_em" rotulo="Sai do ar em (opcional)" tipo="datetime-local" :valor="$banner->termina_em?->format('Y-m-d\TH:i')" />
        </div>

        <label class="flex items-center gap-2 text-sm font-medium">
            <input type="hidden" name="ativo" value="0">
            <input type="checkbox" name="ativo" value="1" class="accent-vinho-700" @checked(old('ativo', $banner->ativo))> Ativo
        </label>

        <div class="flex flex-wrap gap-2 pt-2">
            <button type="submit" class="btn btn-primario">{{ $novo ? 'Cadastrar' : 'Salvar' }}</button>
            <a href="{{ route('admin.banners.index') }}" class="btn btn-secundario">Cancelar</a>
        </div>
    </form>
</x-layouts.admin>
