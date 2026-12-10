<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Email;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Models\Reembolso;
use App\Models\Troca;
use App\Modulos\Estoque\Estoque;
use App\Modulos\Pagamentos\ConfiguracaoPagamento;
use App\Modulos\Pagamentos\Estornos;
use App\Modulos\Pagamentos\Gateways\Simulador;
use App\Modulos\Pagamentos\Pagamentos;
use App\Modulos\Pedidos\Entregas;
use App\Modulos\Pedidos\Reservas;
use App\Modulos\Pedidos\StatusDoPedido;
use App\Modulos\Pedidos\Trocas;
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

    /** Estorno total pelo Mercado Pago (M12b), com motivo. */
    public function estornar(Request $request, Pedido $pedido, Estornos $estornos): RedirectResponse
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'max:180']], [], ['motivo' => 'motivo do estorno']);

        try {
            $reembolso = $estornos->estornarPedido($pedido, 'Estorno pelo painel: '.$dados['motivo']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['estorno' => $e->getMessage()]);
        }

        Auditoria::registrar('pedido_estornado', $pedido, antes: ['status' => $pedido->status],
            depois: ['reembolso' => $reembolso->id, 'situacao' => $reembolso->status, 'valor' => $reembolso->valor_centavos, 'motivo' => $dados['motivo']]);

        return back()->with($reembolso->status === 'falhou' ? 'erro' : 'sucesso', match ($reembolso->status) {
            'concluido' => 'Estorno feito pelo Mercado Pago: o pedido está Estornado.',
            'pendente' => 'Estorno enviado: o Mercado Pago está processando e o pedido muda quando ele confirmar.',
            default => 'O Mercado Pago não fez o estorno: '.$reembolso->erro.' Tente de novo em Reembolsos.',
        });
    }

    public function show(Pedido $pedido, ConfiguracaoPagamento $configuracao, Estornos $estornos, Trocas $trocas, Estoque $estoque): View
    {
        $pedido->load(['itensPrincipais.pecas', 'cupom', 'historico.usuario', 'entreguePor', 'criadoPor', 'cobranca.campanha',
            'cobranca.pagamentos' => fn ($q) => $q->with('registradoPor')->latest('id')]);

        return view('admin.pedidos.show', [
            'pedido' => $pedido,
            // E-mails do pedido e os da cobrança dele (encomenda: link, lembretes...), RF-PED-02.
            'emails' => Email::query()
                ->where('pedido_id', $pedido->id)
                ->when($pedido->cobranca_id, fn ($q, $id) => $q->orWhere(fn ($q) => $q->where('cobranca_id', $id)->whereNull('pedido_id')))
                ->latest('id')->get(),
            'simulavel' => $configuracao->simuladorPermitido() ? $this->pagamentoSimulavel($pedido) : null,
            'estornavel' => $estornos->pagamentoEstornavel($pedido),
            'reembolsos' => $pedido->cobranca_id ? Reembolso::query()->where('cobranca_id', $pedido->cobranca_id)->latest('id')->get() : collect(),
            'trocas' => Troca::query()->where('pedido_id', $pedido->id)->with(['origem', 'destino', 'usuario'])->latest('id')->get(),
            // Troca (RF-PED-04): peças e tamanhos possíveis, com o disponível de cada tamanho.
            'opcoesTroca' => $trocas->permitida($pedido)
                ? $trocas->opcoes($pedido)->map(fn ($o) => [
                    'item' => $o['item'],
                    'destinos' => $o['destinos']->map(fn ($v) => ['id' => $v->id, 'descricao' => $v->descricao(), 'disponivel' => $estoque->disponivel($v)]),
                ])
                : collect(),
            'prazoTroca' => $trocas->prazo($pedido),
            'dentroDoPrazoTroca' => $trocas->dentroDoPrazo($pedido),
        ]);
    }

    /** O admin tratou o alerta (pago sem estoque, estorno, contestação, duplicidade) e registra o que fez. */
    public function resolver(Request $request, Pedido $pedido, StatusDoPedido $status): RedirectResponse
    {
        $nota = $request->validate(['nota' => ['required', 'string', 'min:3', 'max:180']], [], ['nota' => 'o que foi feito'])['nota'];

        try {
            DB::transaction(function () use ($pedido, $status, $nota) {
                $status->resolverAtencao($pedido, $nota);
                Auditoria::registrar('pedido_atencao_resolvida', $pedido, depois: ['nota' => $nota]);
            });
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['nota' => $e->getMessage()]);
        }

        return redirect()->route('admin.pedidos.show', $pedido)->with('sucesso', "Alerta do pedido {$pedido->codigo} resolvido.");
    }

    /** Só no computador de desenvolvimento: simula o que o Mercado Pago avisaria depois do pagamento. */
    public function simular(Request $request, Pedido $pedido, ConfiguracaoPagamento $configuracao, Simulador $simulador, Pagamentos $pagamentos): RedirectResponse
    {
        abort_unless($configuracao->simuladorPermitido(), 404);
        $resultado = $request->validate(['resultado' => ['required', 'in:estornado,contestado,aprovado']])['resultado'];

        $pagamento = $this->pagamentoSimulavel($pedido) ?? abort(422, 'Não há pagamento do simulador aprovado ou contestado.');
        $simulador->definir($pagamento->mp_pagamento_id, $resultado);
        $pagamentos->sincronizar($pagamento);

        return redirect()->route('admin.pedidos.show', $pedido)->with('sucesso', 'Aviso do simulador aplicado.');
    }

    private function pagamentoSimulavel(Pedido $pedido): ?Pagamento
    {
        return Pagamento::query()
            ->where('cobranca_id', $pedido->cobranca_id)
            ->where('origem', 'simulador')
            ->whereIn('status', ['aprovado', 'contestado'])
            ->latest('id')
            ->first();
    }

    /** Ajuste individual da produção (RN-33): uma encomenda paga por vez. */
    public function avancar(Request $request, Pedido $pedido, Entregas $entregas): RedirectResponse
    {
        $acao = $request->validate(['acao' => ['required', Rule::in(['em_producao', 'pronto_retirada'])]])['acao'];
        abort_unless($pedido->campanha !== null, 404);

        try {
            $mudou = $entregas->avancar($pedido->campanha, $acao, [$pedido->id]);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['acao' => $e->getMessage()]);
        }
        if ($mudou === 0) {
            throw ValidationException::withMessages(['acao' => 'Este pedido não está no status certo para essa mudança.']);
        }

        return back()->with('sucesso', "Pedido {$pedido->codigo}: ".Pedido::STATUS[$acao].'. O cliente recebe e-mail.');
    }

    public function cancelar(Request $request, Pedido $pedido, StatusDoPedido $status, Reservas $reservas): RedirectResponse
    {
        $motivo = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:200']])['motivo'];
        $encomenda = $pedido->tipo === 'encomenda';

        try {
            DB::transaction(function () use ($pedido, $status, $reservas, $motivo, $encomenda) {
                $antes = $pedido->status;
                if ($encomenda) {
                    $reservas->cancelar($pedido, $motivo); // recalcula a cobrança das outras reservas do cliente
                } else {
                    $status->cancelar($pedido, $motivo);
                    $pedido->cobranca?->status === 'pendente' && $pedido->cobranca->forceFill(['status' => 'cancelada'])->save();
                }
                Auditoria::registrar('pedido_cancelado', $pedido, antes: ['status' => $antes], depois: ['status' => 'cancelado', 'motivo' => $motivo]);
            });
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['motivo' => $e->getMessage()]);
        }

        return redirect()->route('admin.pedidos.show', $pedido)->with('sucesso', $encomenda
            ? "Reserva {$pedido->codigo} cancelada. O valor a pagar do cliente foi recalculado."
            : "Pedido {$pedido->codigo} cancelado. As peças voltaram a ficar disponíveis.");
    }
}
