<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Pedido;
use App\Modulos\Pedidos\StatusDoPedido;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/** Pedidos (versão básica de RF-PED-01/02/05; filtros completos, retirada e trocas no M11/M12). */
class PedidoController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(Pedido::STATUS))],
            'busca' => ['nullable', 'string', 'max:120'],
            'atencao' => ['nullable', 'boolean'],
        ]);

        $pedidos = Pedido::query()
            ->when($filtros['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($request->boolean('atencao'), fn ($q) => $q->where('precisa_atencao', true))
            ->when($filtros['busca'] ?? null, function ($q, $busca) {
                $termo = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($busca)).'%';
                $q->where(fn ($q) => $q->where('codigo', 'like', $termo)
                    ->orWhere('cliente_nome', 'like', $termo)
                    ->orWhere('cliente_email', 'like', $termo));
            })
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.pedidos.index', ['pedidos' => $pedidos, 'filtros' => $filtros]);
    }

    public function show(Pedido $pedido): View
    {
        $pedido->load(['itensPrincipais.pecas', 'cupom', 'historico.usuario', 'cobranca.pagamentos' => fn ($q) => $q->latest('id')]);

        return view('admin.pedidos.show', ['pedido' => $pedido]);
    }

    public function cancelar(Request $request, Pedido $pedido, StatusDoPedido $status): RedirectResponse
    {
        $motivo = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:200']])['motivo'];

        try {
            DB::transaction(function () use ($pedido, $status, $motivo) {
                $antes = $pedido->status;
                $status->cancelar($pedido, $motivo);
                $pedido->cobranca?->status === 'pendente' && $pedido->cobranca->forceFill(['status' => 'cancelada'])->save();
                Auditoria::registrar('pedido_cancelado', $pedido, antes: ['status' => $antes], depois: ['status' => 'cancelado', 'motivo' => $motivo]);
            });
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['motivo' => $e->getMessage()]);
        }

        return redirect()->route('admin.pedidos.show', $pedido)->with('sucesso', "Pedido {$pedido->codigo} cancelado. As peças voltaram a ficar disponíveis.");
    }
}
