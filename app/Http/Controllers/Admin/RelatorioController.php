<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modulos\Relatorios\Exportacao;
use App\Modulos\Relatorios\Periodo;
use App\Modulos\Relatorios\Relatorios;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Relatórios com abas, período e exportação Excel/CSV (RF-REL-01..04). */
class RelatorioController extends Controller
{
    public function index(Request $request, Relatorios $relatorios): View
    {
        [$aba, $periodo] = $this->filtros($request);

        return view('admin.relatorios.index', [
            'aba' => $aba,
            'periodo' => $periodo,
            'tabelas' => $relatorios->aba($aba, $periodo),
        ]);
    }

    public function exportar(Request $request, string $formato, Relatorios $relatorios, Exportacao $exportacao): Response
    {
        abort_unless(in_array($formato, ['xlsx', 'csv'], true), 404);
        [$aba, $periodo] = $this->filtros($request);
        $tabelas = $relatorios->aba($aba, $periodo);
        $cabecalho = Relatorios::ABAS[$aba].' · '.$periodo->descricao();
        $nome = 'relatorio-'.Str::slug(Relatorios::ABAS[$aba]).'-'.$periodo->inicio->format('Y-m-d').'-a-'.$periodo->fim->format('Y-m-d').'.'.$formato;

        if ($formato === 'csv') {
            return response($exportacao->csv($tabelas, $cabecalho), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.$nome.'"',
            ]);
        }

        return response()->download($exportacao->xlsx($tabelas, $cabecalho), $nome)->deleteFileAfterSend();
    }

    /** @return array{0: string, 1: Periodo} */
    private function filtros(Request $request): array
    {
        $dados = $request->validate([
            'aba' => ['nullable', Rule::in(array_keys(Relatorios::ABAS))],
            'de' => ['nullable', 'date'],
            'ate' => ['nullable', 'date'],
            'teste' => ['nullable', 'boolean'],
        ]);

        return [$dados['aba'] ?? 'resumo', Periodo::de($dados['de'] ?? null, $dados['ate'] ?? null, $request->boolean('teste'))];
    }
}
