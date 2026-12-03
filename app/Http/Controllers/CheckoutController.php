<?php

namespace App\Http\Controllers;

use App\Modulos\Pagamentos\ConfiguracaoPagamento;
use App\Modulos\Pedidos\Carrinho;
use App\Modulos\Pedidos\CarrinhoMudou;
use App\Modulos\Pedidos\Checkout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Checkout de página única (RF-CHK-04/05/06/07). */
class CheckoutController extends Controller
{
    public function show(ConfiguracaoPagamento $configuracao): View
    {
        return view('loja.checkout', ['disponivel' => $configuracao->disponivel()]);
    }

    public function finalizar(Request $request, Checkout $checkout, ConfiguracaoPagamento $configuracao): JsonResponse
    {
        $dados = $request->validate([
            'itens' => ['required', 'array', 'min:1', 'max:'.Carrinho::MAX_ITENS],
            'itens.*' => ['array'],
            'cupom' => ['nullable', 'string', 'max:40'],
            'nome' => ['required', 'string', 'min:3', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'whatsapp' => ['required', 'string', 'regex:/^[\d\s()+-]{10,20}$/'],
            'curso' => ['required', 'string', 'max:80'],
            'periodo' => ['required', 'string', 'max:40'],
            'aceite_termos' => ['accepted'],
            'whatsapp_autorizado' => ['boolean'],
        ], [
            'whatsapp.regex' => 'Informe o WhatsApp com DDD, ex.: (38) 99999-9999.',
            'aceite_termos.accepted' => 'É preciso aceitar os Termos e a Política de privacidade.',
        ], [
            'nome' => 'nome',
            'whatsapp' => 'WhatsApp',
            'periodo' => 'período',
        ]);

        if (! $configuracao->disponivel()) {
            return response()->json(['mensagem' => 'O pagamento online está indisponível no momento. Fale com a atlética.'], 503);
        }

        try {
            $pedido = $checkout->finalizar($dados['itens'], $dados['cupom'] ?? null, [
                'nome' => trim($dados['nome']),
                'email' => $dados['email'],
                'whatsapp' => preg_replace('/\D/', '', $dados['whatsapp']),
                'curso' => trim($dados['curso']),
                'periodo' => trim($dados['periodo']),
                'whatsapp_autorizado' => $request->boolean('whatsapp_autorizado'),
            ]);
        } catch (CarrinhoMudou $e) {
            return response()->json(['mensagem' => $e->getMessage(), 'carrinho' => $e->resumo], 409);
        }

        return response()->json(['url' => route('loja.pagamento', $pedido->cobranca)]);
    }
}
