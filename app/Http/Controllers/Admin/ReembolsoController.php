<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Pagamento;
use App\Models\Reembolso;
use App\Modulos\Pagamentos\Estornos;
use App\Modulos\Pedidos\PagamentoManual;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reembolsos (RF-MAN-05, RN-36): devoluções manuais pendentes e estornos automáticos que falharam. */
class ReembolsoController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = $request->validate(['status' => ['nullable', Rule::in(array_keys(Reembolso::STATUS))]]);
        $status = $filtros['status'] ?? null;

        $reembolsos = Reembolso::query()
            ->with(['cobranca.cliente', 'cobranca.campanha', 'cobranca.pedidos', 'pagamento', 'registradoPor'])
            ->when($status, fn ($q) => $q->where('status', $status), fn ($q) => $q->emAberto())
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.reembolsos.index', [
            'reembolsos' => $reembolsos,
            'status' => $status,
            'metodos' => array_intersect_key(Pagamento::METODOS, array_flip(Pagamento::METODOS_MANUAIS)),
        ]);
    }

    /** Admin devolveu o dinheiro de um pagamento manual. */
    public function concluir(Request $request, Reembolso $reembolso, Estornos $estornos): RedirectResponse
    {
        $dados = $request->validate([
            'metodo' => ['required', Rule::in(Pagamento::METODOS_MANUAIS)],
            'devolvido_em' => ['required', 'date', 'before_or_equal:today'],
            'comprovante' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ], ['devolvido_em.before_or_equal' => 'A data da devolução não pode ser no futuro.'],
            ['metodo' => 'forma da devolução', 'devolvido_em' => 'data da devolução']);

        try {
            $reembolso = $estornos->concluirManual($reembolso, new PagamentoManual(
                $dados['metodo'], VendaManualController::dataDoPagamento($dados['devolvido_em']), $request->file('comprovante'),
            ));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(["reembolso_{$reembolso->id}" => $e->getMessage()]);
        }

        Auditoria::registrar('reembolso_concluido', $reembolso, antes: ['status' => 'pendente'],
            depois: ['status' => 'concluido', 'valor' => $reembolso->valor_centavos, 'metodo' => $dados['metodo']]);

        return back()->with('sucesso', 'Devolução registrada.');
    }

    /** Estorno automático que falhou: tenta de novo no provedor. */
    public function tentar(Reembolso $reembolso, Estornos $estornos): RedirectResponse
    {
        if ($reembolso->tipo !== 'automatico' || $reembolso->status !== 'falhou') {
            throw ValidationException::withMessages(["reembolso_{$reembolso->id}" => 'Só estornos que falharam podem ser tentados de novo.']);
        }

        $reembolso = $estornos->processar($reembolso);
        Auditoria::registrar('reembolso_tentado', $reembolso, depois: ['status' => $reembolso->status, 'erro' => $reembolso->erro]);

        return back()->with($reembolso->status === 'falhou' ? 'erro' : 'sucesso', match ($reembolso->status) {
            'concluido' => 'Estorno feito pelo Mercado Pago.',
            'pendente' => 'Estorno enviado: o Mercado Pago está processando.',
            default => 'O estorno falhou de novo: '.$reembolso->erro,
        });
    }

    public function comprovante(Reembolso $reembolso): StreamedResponse
    {
        $disco = Storage::disk(Pagamento::DISCO_COMPROVANTES);
        abort_if($reembolso->comprovante === null || ! $disco->exists($reembolso->comprovante), 404);

        return $disco->response($reembolso->comprovante, 'devolucao-'.$reembolso->id.'.'.pathinfo($reembolso->comprovante, PATHINFO_EXTENSION), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
