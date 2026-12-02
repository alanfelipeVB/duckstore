<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CategoriaController extends Controller
{
    public function index(): View
    {
        return view('admin.categorias.index', [
            'categorias' => Categoria::query()->ordenados()->withCount('produtos')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $nome = $this->validarNome($request);
        Categoria::create(['nome' => $nome, 'slug' => $this->slug($nome), 'ativo' => true]);

        return back()->with('sucesso', "Categoria “{$nome}” criada.");
    }

    public function update(Request $request, Categoria $categoria): RedirectResponse
    {
        $nome = $this->validarNome($request, $categoria);
        $categoria->update(['nome' => $nome, 'slug' => $this->slug($nome, $categoria->id)]);

        return back()->with('sucesso', 'Categoria renomeada.');
    }

    public function alternarAtivo(Categoria $categoria): RedirectResponse
    {
        $categoria->update(['ativo' => ! $categoria->ativo]);

        return back()->with('sucesso', $categoria->ativo ? 'Categoria visível na loja.' : 'Categoria oculta na loja.');
    }

    public function destroy(Categoria $categoria): RedirectResponse
    {
        if ($categoria->produtos()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['ativo' => 'Esta categoria tem produtos. Mude-os de categoria ou apenas oculte a categoria.']);
        }

        $categoria->delete();

        return back()->with('sucesso', 'Categoria excluída.');
    }

    public function mover(Request $request, Categoria $categoria): RedirectResponse
    {
        $categoria->mover($request->validate(['direcao' => ['required', 'in:cima,baixo']])['direcao']);

        return back();
    }

    private function validarNome(Request $request, ?Categoria $categoria = null): string
    {
        return trim($request->validateWithBag('categoria', [
            'nome' => ['required', 'string', 'max:80', Rule::unique('categorias', 'nome')->ignore($categoria)],
        ], ['nome.unique' => 'Já existe uma categoria com esse nome.'], ['nome' => 'nome da categoria'])['nome']);
    }

    private function slug(string $nome, ?int $ignorar = null): string
    {
        $base = Str::slug($nome) ?: 'categoria';
        $slug = $base;

        for ($i = 2; Categoria::where('slug', $slug)->when($ignorar, fn ($q) => $q->whereKeyNot($ignorar))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
