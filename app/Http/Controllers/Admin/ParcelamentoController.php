<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TabelaJuros;
use App\Modulos\Conteudo\Configuracoes;
use App\Modulos\Precificacao\Juros;
use App\Support\Dinheiro;
use App\Support\Percentual;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Parcelamento no cartão: máximo de parcelas, parcela mínima e juros por faixa (RF-JUR-01/02). */
class ParcelamentoController extends Controller
{
    public function __construct(private readonly Juros $juros, private readonly Configuracoes $configuracoes) {}

    public function edit(): View
    {
        return view('admin.parcelamento.edit', [
            'maximo' => $this->juros->maximoDeParcelas(),
            'minima' => $this->juros->parcelaMinima(),
            'tabela' => $this->juros->tabela(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'parcelas_maximo' => ['required', 'integer', 'min:1', 'max:'.Juros::MAXIMO_ABSOLUTO],
            'parcela_minima' => ['required', 'regex:'.Dinheiro::REGEX],
            'percentuais' => ['array'],
            'percentuais.*' => ['nullable', 'regex:'.Percentual::REGEX],
        ], [
            'parcela_minima.regex' => 'Informe o valor como 20,00.',
            'percentuais.*.regex' => 'Informe o percentual como 4,5 ou deixe vazio.',
        ], [
            'parcelas_maximo' => 'máximo de parcelas',
            'parcela_minima' => 'parcela mínima',
        ]);

        $percentuais = [];
        foreach ($dados['percentuais'] ?? [] as $parcelas => $valor) {
            $parcelas = (int) $parcelas;
            $centesimos = Percentual::paraCentesimos($valor);
            if ($centesimos === null || $parcelas < 2 || $parcelas > Juros::MAXIMO_ABSOLUTO) {
                continue;
            }
            if ($centesimos > 10000) {
                throw ValidationException::withMessages(["percentuais.{$parcelas}" => 'Use no máximo 100%.']);
            }
            $percentuais[$parcelas] = $centesimos;
        }

        DB::transaction(function () use ($dados, $percentuais) {
            $this->configuracoes->salvar([
                'parcelas_maximo' => (int) $dados['parcelas_maximo'],
                'parcela_minima_centavos' => Dinheiro::paraCentavos($dados['parcela_minima']),
            ]);

            // Uma linha por faixa preenchida; cada mudança fica na auditoria.
            foreach (TabelaJuros::all() as $linha) {
                if (! array_key_exists($linha->parcelas, $percentuais)) {
                    $linha->delete();
                } elseif ($linha->percentual_centesimos !== $percentuais[$linha->parcelas]) {
                    $linha->update(['percentual_centesimos' => $percentuais[$linha->parcelas]]);
                }
                unset($percentuais[$linha->parcelas]);
            }
            foreach ($percentuais as $parcelas => $centesimos) {
                TabelaJuros::create(['parcelas' => $parcelas, 'percentual_centesimos' => $centesimos]);
            }
        });

        return back()->with('sucesso', 'Parcelamento salvo.');
    }
}
