<x-layouts.admin :titulo="'Editar: '.$pagina->titulo">
    <form method="POST" action="{{ route('admin.paginas.update', $pagina) }}" class="space-y-4"
          x-data="{
              aba: 'escrever',
              texto: @js(old('conteudo', $pagina->conteudo)),
              html: '',
              carregando: false,
              async previa() {
                  this.aba = 'previa';
                  this.carregando = true;
                  const resposta = await fetch(@js(route('admin.paginas.previa')), {
                      method: 'POST',
                      headers: { 'Content-Type': 'application/json', 'Accept': 'text/html',
                                 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                      body: JSON.stringify({ conteudo: this.texto }),
                  });
                  this.html = resposta.ok ? await resposta.text() : '<p>Não foi possível gerar a prévia.</p>';
                  this.carregando = false;
              },
          }">
        @csrf
        @method('PUT')

        <div class="cartao p-6">
            <x-campo nome="titulo" rotulo="Título" :valor="$pagina->titulo" required maxlength="120" />
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <div class="cartao overflow-hidden lg:col-span-2">
                <div class="flex border-b border-zinc-200 text-sm font-semibold" role="tablist">
                    <button type="button" role="tab" @click="aba = 'escrever'" :aria-selected="aba === 'escrever'"
                            class="px-4 py-3" :class="aba === 'escrever' ? 'border-b-2 border-vinho-700 text-vinho-800' : 'text-zinc-500'">Escrever</button>
                    <button type="button" role="tab" @click="previa()" :aria-selected="aba === 'previa'"
                            class="px-4 py-3" :class="aba === 'previa' ? 'border-b-2 border-vinho-700 text-vinho-800' : 'text-zinc-500'">Prévia</button>
                </div>

                <div x-show="aba === 'escrever'" class="p-4">
                    <label for="campo-conteudo" class="sr-only">Texto da página</label>
                    <textarea id="campo-conteudo" name="conteudo" x-model="texto" rows="24" required
                              class="campo font-mono text-sm leading-relaxed @error('conteudo') campo-erro @enderror"></textarea>
                    @error('conteudo') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
                </div>

                <div x-show="aba === 'previa'" x-cloak class="min-h-96 p-6">
                    <p x-show="carregando" class="text-sm text-zinc-500">Gerando prévia…</p>
                    <div x-show="!carregando" class="conteudo" x-html="html"></div>
                </div>
            </div>

            <aside class="cartao h-fit p-5 text-sm">
                <h2 class="font-semibold">Guia rápido</h2>
                <dl class="mt-3 space-y-3 text-zinc-700">
                    <div><dt class="font-mono text-xs text-vinho-700">## Título</dt><dd>título de seção</dd></div>
                    <div><dt class="font-mono text-xs text-vinho-700">### Subtítulo</dt><dd>título menor</dd></div>
                    <div><dt class="font-mono text-xs text-vinho-700">**negrito**</dt><dd><strong>negrito</strong></dd></div>
                    <div><dt class="font-mono text-xs text-vinho-700">*itálico*</dt><dd><em>itálico</em></dd></div>
                    <div><dt class="font-mono text-xs text-vinho-700">- item</dt><dd>lista com marcadores</dd></div>
                    <div><dt class="font-mono text-xs text-vinho-700">1. item</dt><dd>lista numerada</dd></div>
                    <div><dt class="font-mono text-xs text-vinho-700">[texto](https://…)</dt><dd>link</dd></div>
                    <div><dt class="text-xs text-zinc-500">Linha em branco</dt><dd>novo parágrafo</dd></div>
                </dl>
            </aside>
        </div>

        <div class="flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primario">Salvar</button>
            <a href="{{ route('admin.paginas.index') }}" class="btn btn-secundario">Cancelar</a>
        </div>
    </form>
</x-layouts.admin>
