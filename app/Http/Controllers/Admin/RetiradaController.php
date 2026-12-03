<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Modulos\Pedidos\Entregas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Tela de retirada para o celular (RF-PED-03): busca por nome, e-mail ou número, confere os itens
 * e marca como retirado. Sem busca, mostra tudo o que está pronto para retirar.
 */
class RetiradaController extends Controller
{
    public function index(Request $request): View
    {
        $busca = trim((string) ($request->validate(['busca' => ['nullable', 'string', 'max:100']])['busca'] ?? ''));

        $consulta = Pedido::query()->with(['itensPrincipais.pecas', 'cupom', 'campanha', 'entreguePor']);
        if ($busca !== '') {
            $termo = '%'.str_replace(['%', '_'], ['\%', '\_'], $busca).'%';
            $consulta->where(fn (Builder $q) => $q->where('codigo', 'like', $termo)->orWhere('cliente_nome', 'like', $termo)->orWhere('cliente_email', 'like', $termo))
                ->whereIn('status', Pedido::PAGOS)
                ->orderByRaw("FIELD(status, 'pronto_retirada', 'pago', 'em_producao', 'retirado')")
                ->latest('id');
        } else {
            $consulta->where(fn (Builder $q) => $q->where(fn ($q) => $q->where('tipo', 'estoque')->where('status', 'pago'))
                ->orWhere(fn ($q) => $q->where('tipo', 'encomenda')->where('status', 'pronto_retirada')))
                ->orderBy('cliente_nome');
        }

        return view('admin.retirada.index', ['busca' => $busca, 'pedidos' => $consulta->limit(50)->get()]);
    }

    public function retirar(Request $request, Pedido $pedido, Entregas $entregas): RedirectResponse
    {
        $nome = $request->validate(['retirado_por_nome' => ['nullable', 'string', 'max:120']])['retirado_por_nome'] ?? null;

        try {
            $entregas->retirar($pedido, $nome);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(["retirada_{$pedido->id}" => $e->getMessage()]);
        }

        return back()->with('sucesso', "Pedido {$pedido->codigo} entregue a ".($nome ?: $pedido->cliente_nome).'. O comprovante vai por e-mail.');
    }
}
