<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Cliente;
use App\Modulos\Clientes\Anonimizacao;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/** Cliente: dados, pedidos e anonimização a pedido (RF-LGP-01). */
class ClienteController extends Controller
{
    public function show(Cliente $cliente, Anonimizacao $anonimizacao): View
    {
        return view('admin.clientes.show', [
            'cliente' => $cliente,
            'pedidos' => $cliente->pedidos()->latest('id')->get(),
            'impedimentos' => $anonimizacao->impedimentos($cliente),
        ]);
    }

    public function anonimizar(Request $request, Cliente $cliente, Anonimizacao $anonimizacao): RedirectResponse
    {
        $request->validate(['confirmacao' => ['accepted']], ['confirmacao.accepted' => 'Confirme que o cliente pediu a exclusão dos dados.']);

        try {
            $anonimizacao->anonimizar($cliente);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['anonimizar' => $e->getMessage()]);
        }

        // Sem dados pessoais no registro: só o id e quem fez.
        Auditoria::registrar('cliente_anonimizado', $cliente);

        return back()->with('sucesso', 'Cliente anonimizado. Valores e pedidos continuam nos relatórios, sem dados pessoais.');
    }
}
