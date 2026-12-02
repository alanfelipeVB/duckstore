<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pagina;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Páginas institucionais (Como funciona, Termos e trocas, Privacidade). Só edição: as três são fixas.
 */
class PaginaController extends Controller
{
    public function index(): View
    {
        Pagina::garantirFixas();

        return view('admin.paginas.index', [
            'paginas' => Pagina::query()->with('autor')->get()->sortBy(fn (Pagina $p) => array_search($p->slug, array_keys(Pagina::FIXAS))),
        ]);
    }

    public function edit(Pagina $pagina): View
    {
        return view('admin.paginas.form', ['pagina' => $pagina]);
    }

    public function update(Request $request, Pagina $pagina): RedirectResponse
    {
        $dados = $request->validate([
            'titulo' => ['required', 'string', 'max:120'],
            'conteudo' => ['required', 'string', 'max:60000'],
        ], [], ['titulo' => 'título', 'conteudo' => 'texto']);

        $pagina->update([...$dados, 'atualizado_por' => $request->user()->id]);

        return redirect()->route('admin.paginas.index')->with('sucesso', "Página “{$pagina->titulo}” salva.");
    }

    /** Prévia do Markdown no editor. */
    public function previa(Request $request): Response
    {
        $texto = $request->validate(['conteudo' => ['nullable', 'string', 'max:60000']])['conteudo'] ?? '';

        return response(Pagina::markdown($texto));
    }
}
