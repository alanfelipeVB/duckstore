<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\ItemPedido;
use App\Models\Pedido;
use App\Models\Variacao;
use App\Modulos\Pedidos\Trocas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Registrar troca de tamanho (RF-PED-04). */
class TrocaController extends Controller
{
    public function store(Request $request, Pedido $pedido, Trocas $trocas): RedirectResponse
    {
        $dados = $request->validate([
            'item_id' => ['required', 'integer'],
            'variacao_id' => ['required', 'integer'],
            'quantidade' => ['required', 'integer', 'min:1', 'max:10'],
            'sem_uso' => ['accepted'],
            'excecao' => ['nullable', 'boolean'],
            'motivo_excecao' => ['nullable', 'required_if_accepted:excecao', 'string', 'max:180'],
        ], [
            'sem_uso.accepted' => 'Confirme que a peça está sem uso (RN-39).',
            'motivo_excecao.required_if_accepted' => 'Escreva o motivo da exceção ao prazo.',
        ], ['variacao_id' => 'tamanho novo', 'item_id' => 'peça']);

        $item = ItemPedido::query()->where('pedido_id', $pedido->id)->find($dados['item_id']);
        $destino = Variacao::query()->find($dados['variacao_id']);
        if ($item === null || $destino === null) {
            throw ValidationException::withMessages(['troca' => 'Escolha a peça e o tamanho novo.']);
        }

        try {
            $troca = $trocas->registrar($pedido, $item, $destino, (int) $dados['quantidade'], true,
                $request->boolean('excecao') ? $dados['motivo_excecao'] : null);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['troca' => $e->getMessage()]);
        }

        Auditoria::registrar('troca_registrada', $pedido, depois: [
            'item' => $item->nome_produto,
            'de' => $troca->variacao_origem_id,
            'para' => $troca->variacao_destino_id,
            'quantidade' => $troca->quantidade,
            'excecao_prazo' => $troca->excecao_prazo,
            'motivo' => $troca->observacao,
        ]);

        return back()->with('sucesso', 'Troca registrada: estoque ajustado e comprovante enviado ao cliente.');
    }
}
