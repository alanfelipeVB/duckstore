<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Campanha;
use App\Models\Pedido;
use App\Modulos\Campanhas\ListaDeProducao;
use App\Modulos\Pedidos\Entregas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Produção da campanha (RF-CMP-06/07): lista de produção, exportação e status em lote.
 * A lista é prévia desde a Data X; o lote só depois da Data Y (campanha encerrada).
 */
class ProducaoController extends Controller
{
    public function show(Campanha $campanha, ListaDeProducao $lista): View
    {
        abort_unless($campanha->precosTravados(), 404);

        return view('admin.campanhas.producao', [
            'campanha' => $campanha,
            'lista' => $lista->montar($campanha),
            'liberada' => in_array($campanha->status, Entregas::CAMPANHA_PRODUZINDO, true),
            'pedidos' => $campanha->pedidos()->whereIn('status', Pedido::PAGOS)->with('itensPrincipais')
                ->orderBy('cliente_nome')->orderBy('id')->get(),
        ]);
    }

    public function exportar(Campanha $campanha, ListaDeProducao $lista): BinaryFileResponse
    {
        abort_unless($campanha->precosTravados(), 404);

        return response()->download($lista->exportar($campanha), 'producao-'.Str::slug($campanha->nome).'.xlsx')->deleteFileAfterSend();
    }

    public function status(Request $request, Campanha $campanha, Entregas $entregas): RedirectResponse
    {
        $dados = $request->validate([
            'acao' => ['required', Rule::in(['em_producao', 'pronto_retirada'])],
            'pedidos' => ['required', 'array', 'min:1'],
            'pedidos.*' => ['integer'],
        ], ['pedidos.required' => 'Escolha ao menos um pedido.']);

        try {
            $mudaram = DB::transaction(function () use ($campanha, $entregas, $dados) {
                $mudaram = $entregas->avancar($campanha, $dados['acao'], $dados['pedidos']);
                Auditoria::registrar('campanha_producao', $campanha, depois: ['status' => $dados['acao'], 'pedidos' => $mudaram]);

                return $mudaram;
            });
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['pedidos' => $e->getMessage()]);
        }

        $rotulo = $dados['acao'] === 'em_producao' ? 'Em produção' : 'Pronto para retirada';

        return back()->with('sucesso', "{$mudaram} pedido(s) marcado(s) como “{$rotulo}”. Os clientes recebem e-mail.");
    }
}
