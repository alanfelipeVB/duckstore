<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TabelaMedidas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Tabelas de medidas reutilizáveis (uma tabela serve para vários produtos).
 */
class TabelaMedidasController extends Controller
{
    public function index(): View
    {
        return view('admin.medidas.index', [
            'tabelas' => TabelaMedidas::query()->withCount('produtos')->orderBy('nome')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.medidas.form', ['tabela' => new TabelaMedidas([
            'colunas' => ['Largura', 'Altura'],
            'linhas' => collect(['P', 'M', 'G', 'GG'])->map(fn ($t) => ['tamanho' => $t, 'valores' => ['', '']])->all(),
        ])]);
    }

    public function store(Request $request): RedirectResponse
    {
        TabelaMedidas::create($this->validar($request));

        return redirect()->route('admin.medidas.index')->with('sucesso', 'Tabela de medidas criada.');
    }

    public function edit(TabelaMedidas $tabela): View
    {
        return view('admin.medidas.form', ['tabela' => $tabela]);
    }

    public function update(Request $request, TabelaMedidas $tabela): RedirectResponse
    {
        $tabela->update($this->validar($request));

        return redirect()->route('admin.medidas.index')->with('sucesso', 'Tabela de medidas atualizada.');
    }

    public function destroy(TabelaMedidas $tabela): RedirectResponse
    {
        if ($tabela->produtos()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['ativo' => 'Esta tabela está em uso por produtos. Troque a tabela desses produtos antes de excluir.']);
        }

        $tabela->delete();

        return redirect()->route('admin.medidas.index')->with('sucesso', 'Tabela de medidas excluída.');
    }

    /** @return array<string, mixed> */
    private function validar(Request $request): array
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:80'],
            'colunas' => ['required', 'array', 'min:1', 'max:8'],
            'colunas.*' => ['required', 'string', 'max:30'],
            'linhas' => ['required', 'array', 'min:1', 'max:20'],
            'linhas.*.tamanho' => ['required', 'string', 'max:20', 'distinct:ignore_case'],
            'linhas.*.valores' => ['array'],
            'linhas.*.valores.*' => ['nullable', 'string', 'max:15'],
            'observacao' => ['nullable', 'string', 'max:300'],
        ], [
            'linhas.*.tamanho.required' => 'Informe o tamanho de cada linha.',
            'linhas.*.tamanho.distinct' => 'Há tamanhos repetidos.',
            'colunas.*.required' => 'Informe o nome de cada medida.',
        ], ['nome' => 'nome da tabela', 'colunas' => 'medidas', 'linhas' => 'tamanhos']);

        $quantidade = count($dados['colunas']);
        $dados['colunas'] = array_values(array_map('trim', $dados['colunas']));
        $dados['linhas'] = collect($dados['linhas'])->values()->map(fn ($linha) => [
            'tamanho' => trim($linha['tamanho']),
            'valores' => array_map(fn ($v) => trim((string) $v), array_slice(array_pad(array_values($linha['valores'] ?? []), $quantidade, ''), 0, $quantidade)),
        ])->all();

        return $dados;
    }
}
