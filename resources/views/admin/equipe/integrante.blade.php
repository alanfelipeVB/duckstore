@php
    use App\Support\Imagens;
    $novo = ! $integrante->exists;
@endphp

<x-layouts.admin :titulo="$novo ? 'Novo integrante' : 'Editar integrante'">
    @if ($diretorias->isEmpty())
        <div class="cartao p-6">
            <p>Crie uma diretoria antes de cadastrar integrantes.</p>
            <a href="{{ route('admin.equipe.index') }}" class="btn btn-primario mt-4">Ir para a Equipe</a>
        </div>
    @else
        <form method="POST" enctype="multipart/form-data" class="cartao max-w-3xl space-y-5 p-6"
              action="{{ $novo ? route('admin.equipe.integrantes.store') : route('admin.equipe.integrantes.update', $integrante) }}">
            @csrf
            @unless ($novo)
                @method('PUT')
            @endunless

            <div>
                <label for="campo-diretoria_id" class="rotulo">Diretoria</label>
                <select id="campo-diretoria_id" name="diretoria_id" required class="campo @error('diretoria_id') campo-erro @enderror">
                    <option value="">Escolha…</option>
                    @foreach ($diretorias as $id => $nome)
                        <option value="{{ $id }}" @selected((int) old('diretoria_id', $integrante->diretoria_id) === $id)>{{ $nome }}</option>
                    @endforeach
                </select>
                @error('diretoria_id') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-campo nome="nome" rotulo="Nome" :valor="$integrante->nome" required maxlength="120" />
                <x-campo nome="cargo" rotulo="Cargo" :valor="$integrante->cargo" required maxlength="80" placeholder="Ex.: Diretora de Esportes" />
            </div>

            <x-admin.imagem nome="foto" rotulo="Foto (opcional)" :atual="Imagens::url($integrante->foto)" proporcao="aspect-square" remover="remover_foto"
                            ajuda="A foto é recortada em formato quadrado (600 × 600 px). JPG, PNG ou WebP até 8 MB." />

            <div>
                <label for="campo-descricao" class="rotulo">Descrição (opcional)</label>
                <textarea id="campo-descricao" name="descricao" rows="3" maxlength="500" class="campo @error('descricao') campo-erro @enderror"
                          placeholder="Uma frase sobre a pessoa ou a função">{{ old('descricao', $integrante->descricao) }}</textarea>
                @error('descricao') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>

            <x-campo nome="instagram" rotulo="Instagram (opcional)" :valor="$integrante->instagram ? '@'.$integrante->instagram : null" placeholder="@usuario" />

            <label class="flex items-center gap-2 text-sm font-medium">
                <input type="hidden" name="ativo" value="0">
                <input type="checkbox" name="ativo" value="1" class="accent-vinho-700" @checked(old('ativo', $integrante->ativo))> Aparece na página Equipe
            </label>

            <div class="flex flex-wrap gap-2 pt-2">
                <button type="submit" class="btn btn-primario">{{ $novo ? 'Cadastrar' : 'Salvar' }}</button>
                <a href="{{ route('admin.equipe.index') }}" class="btn btn-secundario">Cancelar</a>
            </div>
        </form>

        @unless ($novo)
            <form method="POST" action="{{ route('admin.equipe.integrantes.destroy', $integrante) }}" class="mt-4 max-w-3xl text-right"
                  onsubmit="return confirm('Remover {{ e($integrante->nome) }} da equipe?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-perigo">Remover da equipe</button>
            </form>
        @endunless
    @endif
</x-layouts.admin>
