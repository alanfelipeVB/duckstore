<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Modulos\Pedidos\PagamentoManual;
use App\Modulos\Pedidos\VendasManuais;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pagamento manual de cobrança de encomenda (RF-MAN-04) e comprovantes privados. */
class PagamentoManualController extends Controller
{
    public function store(Request $request, Pedido $pedido, VendasManuais $vendas): RedirectResponse
    {
        $dados = $request->validate([
            'metodo' => ['required', Rule::in(Pagamento::METODOS_MANUAIS)],
            'pago_em' => ['required', 'date', 'before_or_equal:today'],
            'comprovante' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ], [
            'pago_em.before_or_equal' => 'A data do pagamento não pode ser no futuro.',
        ], [
            'metodo' => 'forma de pagamento', 'pago_em' => 'data do pagamento', 'comprovante' => 'comprovante',
        ]);

        if ($pedido->cobranca === null) {
            abort(404);
        }

        $antes = $pedido->cobranca->status;
        try {
            $cobranca = $vendas->pagarCobranca($pedido->cobranca, new PagamentoManual(
                $dados['metodo'], VendaManualController::dataDoPagamento($dados['pago_em']), $request->file('comprovante'),
            ));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['pagamento_manual' => $e->getMessage()]);
        }

        Auditoria::registrar('pagamento_manual', $pedido, antes: ['cobranca' => $antes], depois: [
            'cobranca' => $cobranca->status,
            'valor' => $cobranca->valor_centavos,
            'metodo' => $dados['metodo'],
            'pedidos' => $cobranca->pedidos()->pluck('codigo')->all(),
        ]);

        return back()->with('sucesso', 'Pagamento registrado: as reservas da cobrança estão pagas.');
    }

    public function comprovante(Pagamento $pagamento): StreamedResponse
    {
        $disco = Storage::disk(Pagamento::DISCO_COMPROVANTES);
        abort_if($pagamento->comprovante === null || ! $disco->exists($pagamento->comprovante), 404);

        return $disco->response($pagamento->comprovante, 'comprovante-'.$pagamento->id.'.'.pathinfo($pagamento->comprovante, PATHINFO_EXTENSION), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
