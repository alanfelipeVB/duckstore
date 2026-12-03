<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\CampoPersonalizacao;
use App\Models\ItemKit;
use App\Models\Pagamento;
use App\Models\Produto;
use App\Models\Variacao;
use App\Modulos\Catalogo\Vitrine;
use App\Modulos\Estoque\Estoque;
use App\Modulos\Pedidos\CarrinhoMudou;
use App\Modulos\Pedidos\PagamentoManual;
use App\Modulos\Pedidos\VendasManuais;
use App\Support\Dinheiro;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/** Venda manual de estoque e reserva manual de encomenda (RF-MAN-01/02/03). */
class VendaManualController extends Controller
{
    public function create(Vitrine $vitrine, Estoque $estoque): View
    {
        $produtos = $vitrine->produtos()
            ->filter(fn (Produto $p) => ! $p->ehEncomenda() || $p->campanha->aceitaReservaManual())
            ->values();

        return view('admin.vendas.create', [
            'produtos' => $produtos->map(fn (Produto $p) => $this->paraFormulario($p, $estoque))->all(),
            'campanhas' => $produtos->filter(fn (Produto $p) => $p->ehEncomenda())->pluck('campanha')->unique('id')
                ->map(fn ($c) => ['id' => $c->id, 'nome' => $c->nome, 'em_cobranca' => $c->status === 'em_cobranca'])->values()->all(),
            'metodos' => array_intersect_key(Pagamento::METODOS, array_flip(Pagamento::METODOS_MANUAIS)),
        ]);
    }

    public function store(Request $request, VendasManuais $vendas): RedirectResponse
    {
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(['estoque', 'encomenda'])],
            'itens' => ['required', 'json'],
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:254'],
            'whatsapp' => ['nullable', 'string', 'max:20'],
            'curso' => ['nullable', 'string', 'max:80'],
            'periodo' => ['nullable', 'string', 'max:40'],
            'cupom' => ['nullable', 'string', 'max:40'],
            'desconto_manual' => ['nullable', 'string', 'max:20'],
            'justificativa_desconto' => ['nullable', 'string', 'max:200'],
            'ja_pago' => ['nullable', 'boolean'],
            'entregue' => ['nullable', 'boolean'],
            'metodo' => ['required_if:tipo,estoque', 'required_if_accepted:ja_pago', 'nullable', Rule::in(Pagamento::METODOS_MANUAIS)],
            'pago_em' => ['required_if:tipo,estoque', 'required_if_accepted:ja_pago', 'nullable', 'date', 'before_or_equal:today'],
            'comprovante' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ], [
            'pago_em.before_or_equal' => 'A data do pagamento não pode ser no futuro.',
            'metodo.required_if' => 'Escolha a forma de pagamento.',
            'metodo.required_if_accepted' => 'Escolha a forma de pagamento.',
            'pago_em.required_if' => 'Informe a data do pagamento.',
            'pago_em.required_if_accepted' => 'Informe a data do pagamento.',
        ], [
            'itens' => 'itens', 'pago_em' => 'data do pagamento', 'metodo' => 'forma de pagamento',
            'justificativa_desconto' => 'justificativa do desconto', 'comprovante' => 'comprovante',
        ]);

        $descontoManual = $this->centavos($dados['desconto_manual'] ?? null);
        if ($descontoManual > 0 && blank($dados['justificativa_desconto'] ?? null)) {
            throw ValidationException::withMessages(['justificativa_desconto' => 'Explique o motivo do desconto manual (RN-59).']);
        }

        $itens = json_decode($dados['itens'], true);
        if (! is_array($itens) || $itens === []) {
            throw ValidationException::withMessages(['itens' => 'Adicione ao menos um item.']);
        }

        $cliente = array_intersect_key($dados, array_flip(['nome', 'email', 'whatsapp', 'curso', 'periodo']));
        $pagamento = ($dados['tipo'] === 'estoque' || $request->boolean('ja_pago'))
            ? new PagamentoManual($dados['metodo'], $this->dataDoPagamento($dados['pago_em']), $request->file('comprovante'))
            : null;

        try {
            $pedido = $dados['tipo'] === 'estoque'
                ? $vendas->vender($itens, $dados['cupom'] ?? null, $cliente, $descontoManual, $dados['justificativa_desconto'] ?? null, $pagamento, $request->boolean('entregue'))
                : $vendas->reservar($itens, $dados['cupom'] ?? null, $cliente, $descontoManual, $dados['justificativa_desconto'] ?? null, $pagamento);
        } catch (CarrinhoMudou|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['itens' => $e->getMessage()]);
        }

        Auditoria::registrar($dados['tipo'] === 'estoque' ? 'venda_manual' : 'reserva_manual', $pedido, depois: [
            'total' => $pedido->total_centavos,
            'desconto_manual' => $pedido->desconto_manual_centavos,
            'justificativa' => $pedido->justificativa_desconto,
            'status' => $pedido->status,
        ]);

        return redirect()->route('admin.pedidos.show', $pedido)->with('sucesso', match (true) {
            $pedido->status === 'retirado' => "Venda {$pedido->codigo} registrada e entregue.",
            $pedido->tipo === 'estoque' => "Venda {$pedido->codigo} registrada: o pedido aparece na Retirada.",
            $pedido->status === 'pago' => "Reserva {$pedido->codigo} registrada e paga.",
            default => "Reserva {$pedido->codigo} registrada.",
        });
    }

    /** Hoje: a hora do registro; dia passado: meio-dia (a data é o que vale nos relatórios). */
    public static function dataDoPagamento(string $data): Carbon
    {
        $dia = Carbon::parse($data)->startOfDay();

        return $dia->isToday() ? now() : $dia->setTime(12, 0);
    }

    private function centavos(?string $texto): int
    {
        if (blank($texto)) {
            return 0;
        }
        $limpo = str_replace(['R$', ' ', '.'], '', $texto);
        if (! preg_match('/^\d+(,\d{1,2})?$/', $limpo)) {
            throw ValidationException::withMessages(['desconto_manual' => 'Informe o desconto em reais, ex.: 10,00.']);
        }
        [$reais, $centavos] = array_pad(explode(',', $limpo), 2, '0');

        return (int) $reais * 100 + (int) str_pad($centavos, 2, '0');
    }

    /** Dados do produto para o formulário (preços, opções, estoque disponível, personalização). */
    private function paraFormulario(Produto $produto, Estoque $estoque): array
    {
        $variacoes = fn ($lista, $preco) => $lista->map(fn (Variacao $v) => [
            'id' => $v->id,
            'descricao' => $v->descricao(),
            'preco' => $v->preco_centavos ?? $preco,
            'disponivel' => $produto->ehEncomenda() ? null : $estoque->disponivel($v),
        ])->values()->all();

        return [
            'id' => $produto->id,
            'nome' => $produto->nome,
            'tipo' => $produto->tipo,
            'campanha_id' => $produto->campanha_id,
            'eh_kit' => (bool) $produto->eh_kit,
            'preco' => $produto->preco_centavos,
            'preco_formatado' => Dinheiro::formatar($produto->preco_centavos),
            'variacoes' => $produto->eh_kit ? [] : $variacoes($produto->variacoes, $produto->preco_centavos),
            'pecas' => $produto->eh_kit
                ? $produto->itensKit->flatMap(fn (ItemKit $i) => array_fill(0, $i->quantidade, [
                    'nome' => $i->componente->nome,
                    'variacoes' => $variacoes($i->componente->variacoes, 0),
                ]))->values()->all()
                : [],
            'acrescimo' => $produto->ehEncomenda() && $produto->aceitaPersonalizacao() ? $produto->acrescimo_personalizacao_centavos : 0,
            'campos' => $produto->ehEncomenda() && $produto->aceitaPersonalizacao()
                ? $produto->camposPersonalizacao->map(fn (CampoPersonalizacao $c) => [
                    'id' => $c->id, 'rotulo' => $c->rotulo, 'tipo' => $c->tipo, 'obrigatorio' => (bool) $c->obrigatorio,
                    'max' => $c->max_caracteres, 'minimo' => $c->minimo, 'maximo' => $c->maximo,
                ])->values()->all()
                : [],
        ];
    }
}
