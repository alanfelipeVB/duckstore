<?php

namespace App\Modulos\Pedidos;

use App\Models\Campanha;
use App\Models\Cliente;
use App\Models\Cobranca;
use App\Models\Cupom;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Models\Variacao;
use App\Modulos\Estoque\Estoque;
use App\Modulos\Notificacoes\Emails;
use App\Modulos\Pagamentos\ConfiguracaoPagamento;
use App\Modulos\Precificacao\Calculadora;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

/**
 * Vendas e pagamentos registrados pelo admin (RF-MAN-01..04, RN-31, RN-58..61).
 *
 *  - venda de estoque: baixa na hora e pedido já "Pago" (ou "Retirado", se entregue no balcão);
 *  - reserva de encomenda até a Data Y: depois da Data X a cobrança já nasce aberta; com "Já pago",
 *    a reserva ganha cobrança própria, paga na hora;
 *  - pagamento manual de uma cobrança de encomenda, sempre pelo valor total.
 *
 * Cliente sem e-mail vira um cliente avulso (só nome) e não recebe e-mails.
 */
class VendasManuais
{
    public function __construct(
        private readonly Carrinho $carrinho,
        private readonly Calculadora $calculadora,
        private readonly ConfiguracaoPagamento $configuracao,
        private readonly Estoque $estoque,
        private readonly StatusDoPedido $status,
        private readonly Reservas $reservas,
        private readonly Emails $emails,
    ) {}

    /**
     * @param  array{nome: string, email: ?string, whatsapp: ?string, curso: ?string, periodo: ?string}  $cliente
     *
     * @throws CarrinhoMudou
     */
    public function vender(array $itens, ?string $cupom, array $cliente, int $descontoManual, ?string $justificativa,
        PagamentoManual $pagamento, bool $entregue): Pedido
    {
        return $this->comComprovante($pagamento, function (?string $comprovante) use ($itens, $cupom, $cliente, $descontoManual, $justificativa, $pagamento, $entregue) {
            $email = $this->email($cliente);

            // Trava as variações e o cupom, como o checkout (doc 6.6).
            $variacoes = $this->carrinho->paraPedido($itens, null, null, manual: true)['variacoes'];
            Variacao::query()->whereKey($variacoes)->orderBy('id')->lockForUpdate()->get();
            $this->travarCupom($cupom);
            $this->estoque->esquecerReservas();

            [$conferido, $conta] = $this->conferir($itens, $cupom, $email, $descontoManual, 'estoque');

            $registro = $this->cliente($cliente, $email);
            $cobranca = Cobranca::create([
                'tipo' => 'estoque',
                'cliente_id' => $registro->id,
                'valor_centavos' => $conta['total'],
                'status' => 'pendente',
                'expira_em' => null,
                'teste' => $this->configuracao->modoTeste(),
            ]);

            $pedido = $this->criarPedido('estoque', $registro, $cobranca, null, $cliente, $email, $conferido, $conta, $justificativa, 'aguardando_pagamento');
            $this->status->iniciar($pedido, auth()->id(), 'Venda manual.');

            $this->registrarPagamento($cobranca, $pagamento, $comprovante, collect([$pedido]));

            if ($entregue && $pedido->fresh()->status === 'pago') {
                $this->status->retirar($pedido);
            }

            $this->emails->paraPedido('venda_manual', $pedido, $pagamento->paraEmail()); // RF-NOT-15

            return $pedido->fresh();
        });
    }

    /**
     * Reserva de encomenda pelo admin (RF-MAN-02, RN-31). Com $pagamento ("Já pago"), só depois da Data X.
     *
     * @param  array{nome: string, email: ?string, whatsapp: ?string, curso: ?string, periodo: ?string}  $cliente
     *
     * @throws CarrinhoMudou
     * @throws InvalidArgumentException
     */
    public function reservar(array $itens, ?string $cupom, array $cliente, int $descontoManual, ?string $justificativa,
        ?PagamentoManual $pagamento): Pedido
    {
        return $this->comComprovante($pagamento, function (?string $comprovante) use ($itens, $cupom, $cliente, $descontoManual, $justificativa, $pagamento) {
            $email = $this->email($cliente);

            // Trava a campanha: o fechamento da Data X e o encerramento da Data Y esperam esta reserva.
            $campanhaId = $this->carrinho->paraPedido($itens, null, null, manual: true)['resumo']['campanha']['id'] ?? null;
            if ($campanhaId !== null) {
                Campanha::query()->whereKey($campanhaId)->lockForUpdate()->first();
            }
            $this->travarCupom($cupom);

            [$conferido, $conta] = $this->conferir($itens, $cupom, $email, $descontoManual, 'encomenda');

            $campanha = Campanha::query()->findOrFail($conferido['resumo']['campanha']['id']);
            if (! $campanha->aceitaReservaManual()) {
                throw new CarrinhoMudou($conferido['resumo'], 'Esta campanha não aceita mais reservas (passou da Data Y).');
            }
            $emCobranca = $campanha->status === 'em_cobranca';
            if ($pagamento !== null && ! $emCobranca) {
                throw new InvalidArgumentException('O pagamento só abre depois da Data X: registre só a reserva.');
            }

            $registro = $this->cliente($cliente, $email);

            // "Já pago" tem cobrança própria (não paga junto reservas pendentes do cliente); sem pagamento,
            // soma à cobrança pendente do cliente na campanha (RN-31) ou abre outra.
            $cobranca = ($pagamento === null
                ? Cobranca::query()->where('campanha_id', $campanha->id)->where('cliente_id', $registro->id)
                    ->where('status', 'pendente')->lockForUpdate()->first()
                : null)
                ?? Cobranca::create([
                    'tipo' => 'encomenda',
                    'cliente_id' => $registro->id,
                    'campanha_id' => $campanha->id,
                    'valor_centavos' => 0,
                    'status' => 'pendente',
                    'expira_em' => null,
                    'teste' => $this->configuracao->modoTeste(),
                ]);

            $pedido = $this->criarPedido('encomenda', $registro, $cobranca, $campanha, $cliente, $email, $conferido, $conta, $justificativa,
                $emCobranca ? 'aguardando_pagamento' : 'reservado');
            $this->status->iniciar($pedido, auth()->id(), 'Reserva manual.');

            if ($pagamento !== null) {
                $cobranca->forceFill(['valor_centavos' => $pedido->total_centavos])->save();
                $this->registrarPagamento($cobranca, $pagamento, $comprovante, collect([$pedido]));
                $this->emails->paraPedido('venda_manual', $pedido, $pagamento->paraEmail()); // RF-NOT-15

                return $pedido->fresh();
            }

            $this->reservas->recalcular($cobranca);
            $cobranca->refresh();
            if ($cobranca->aberta()) {
                $this->emails->paraCobranca('link_pagamento', $cobranca); // RN-31: cobrança gerada na hora
            } elseif (! $emCobranca) {
                $this->emails->paraPedido('reserva_confirmada', $pedido); // RF-NOT-03
            }

            return $pedido->fresh();
        });
    }

    /**
     * Pagamento manual de cobrança de encomenda (RF-MAN-04, RN-60): pelo valor total, depois da Data X,
     * também depois da Data Y (RN-30). PIX pendente do cliente é cancelado.
     *
     * @throws InvalidArgumentException
     */
    public function pagarCobranca(Cobranca $cobranca, PagamentoManual $pagamento): Cobranca
    {
        return $this->comComprovante($pagamento, function (?string $comprovante) use ($cobranca, $pagamento) {
            $cobranca = Cobranca::query()->whereKey($cobranca->id)->lockForUpdate()->firstOrFail();
            $campanha = $cobranca->campanha;

            if ($cobranca->tipo !== 'encomenda' || $campanha === null) {
                throw new InvalidArgumentException('Pagamento manual vale para cobranças de encomenda.');
            }
            if (! in_array($cobranca->status, ['pendente', 'nao_paga'], true)) {
                throw new InvalidArgumentException('Esta cobrança não está aguardando pagamento.');
            }
            if (! in_array($campanha->status, ['em_cobranca', 'encerrada', 'em_producao', 'pronta_retirada'], true)) {
                throw new InvalidArgumentException('O pagamento só abre depois da Data X.');
            }

            $pedidos = $cobranca->pedidos()->whereIn('status', [...Pedido::RESERVAS_VALENDO, 'nao_pago'])->orderBy('id')->get();
            if ($pedidos->isEmpty() || $cobranca->valor_centavos <= 0) {
                throw new InvalidArgumentException('Não há valor a pagar nesta cobrança.');
            }

            $cobranca->pagamentos()->where('status', 'pendente')->get()
                ->each(fn (Pagamento $p) => $p->update(['status' => 'cancelado', 'motivo_recusa' => 'Pagamento registrado manualmente.']));

            $this->registrarPagamento($cobranca, $pagamento, $comprovante, $pedidos);
            $this->emails->paraCobranca('pagamento_manual', $cobranca, $pagamento->paraEmail()); // RF-NOT-16

            return $cobranca->fresh();
        });
    }

    /** Guarda o comprovante antes e apaga o arquivo se a operação falhar. */
    private function comComprovante(?PagamentoManual $pagamento, callable $operacao): mixed
    {
        $caminho = $pagamento?->comprovante?->store('comprovantes/'.now()->format('Y/m'), Pagamento::DISCO_COMPROVANTES) ?: null;

        try {
            return DB::transaction(fn () => $operacao($caminho));
        } catch (Throwable $e) {
            if ($caminho !== null) {
                Storage::disk(Pagamento::DISCO_COMPROVANTES)->delete($caminho);
            }
            throw $e;
        }
    }

    /** @param Collection<int, Pedido> $pedidos */
    private function registrarPagamento(Cobranca $cobranca, PagamentoManual $pagamento, ?string $comprovante, Collection $pedidos): void
    {
        $valor = $cobranca->valor_centavos;

        (new Pagamento)->forceFill([
            'cobranca_id' => $cobranca->id,
            'origem' => 'manual',
            'metodo' => $pagamento->metodo,
            'status' => 'aprovado',
            'parcelas' => 1,
            'valor_base_centavos' => $valor,
            'juros_centavos' => 0,
            'valor_bruto_centavos' => $valor,
            'taxa_mp_centavos' => 0,
            'valor_liquido_centavos' => $valor,
            'comprovante' => $comprovante,
            'registrado_por' => auth()->id(),
            'pago_em' => $pagamento->pagoEm,
        ])->save();

        $cobranca->forceFill(['status' => 'paga', 'paga_em' => $pagamento->pagoEm])->save();

        foreach ($pedidos as $pedido) {
            $this->status->pagar($pedido, $pagamento);
        }
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, int>}
     *
     * @throws CarrinhoMudou
     */
    private function conferir(array $itens, ?string $cupom, ?string $email, int $descontoManual, string $tipo): array
    {
        $conferido = $this->carrinho->paraPedido($itens, $cupom, $email, manual: true);
        $resumo = $conferido['resumo'];

        if (! $resumo['pode_finalizar'] || $resumo['tipo'] !== $tipo || ($tipo === 'encomenda' && $resumo['campanha'] === null)) {
            $erro = collect($resumo['itens'])->first(fn ($l) => ! $l['ok']);
            throw new CarrinhoMudou($resumo, $resumo['aviso']
                ?? ($erro ? ($erro['produto_id'] !== null ? "{$erro['nome']}: {$erro['erro']}" : $erro['erro']) : null)
                ?? ($resumo['tipo'] !== null && $resumo['tipo'] !== $tipo ? 'Escolha só produtos de '.($tipo === 'estoque' ? 'pronta entrega.' : 'encomenda.') : null)
                ?? 'Adicione ao menos um item.');
        }
        if ($resumo['cupom'] !== null && ! $resumo['cupom']['valido']) {
            throw new CarrinhoMudou($resumo, $resumo['cupom']['mensagem'] ?? 'O cupom não pôde ser aplicado.');
        }

        // RN-59: desconto manual depois do cupom; o total nunca fica negativo.
        $conta = $this->calculadora->calcular($resumo['subtotal'], $resumo['desconto'], max(0, $descontoManual));

        return [$conferido, $conta];
    }

    private function criarPedido(string $tipo, Cliente $registro, Cobranca $cobranca, ?Campanha $campanha, array $cliente, ?string $email,
        array $conferido, array $conta, ?string $justificativa, string $status): Pedido
    {
        $resumo = $conferido['resumo'];

        $pedido = Pedido::create([
            'tipo' => $tipo,
            'canal' => 'manual',
            'cliente_id' => $registro->id,
            'cobranca_id' => $cobranca->id,
            'campanha_id' => $campanha?->id,
            'cliente_nome' => $cliente['nome'],
            'cliente_email' => $email,
            'cliente_whatsapp' => $cliente['whatsapp'] ?? null,
            'cliente_curso' => $cliente['curso'] ?? null,
            'cliente_periodo' => $cliente['periodo'] ?? null,
            'status' => $status,
            'subtotal_centavos' => $conta['subtotal'],
            'cupom_id' => $resumo['cupom'] !== null ? Cupom::porCodigo($resumo['cupom']['codigo'])?->id : null,
            'desconto_cupom_centavos' => $conta['desconto_cupom'],
            'desconto_manual_centavos' => $conta['desconto_manual'],
            'justificativa_desconto' => $conta['desconto_manual'] > 0 ? $justificativa : null,
            'total_centavos' => $conta['total'],
            'teste' => $cobranca->teste,
        ]);
        $pedido->forceFill(['criado_por' => auth()->id()])->save();

        foreach ($conferido['linhas'] as $linha) {
            ItensDoPedido::criar($pedido, $linha);
        }

        return $pedido;
    }

    /**
     * Com e-mail: atualiza o cliente com o que foi informado (sem apagar o que já havia).
     * Sem e-mail: cliente avulso, só para este pedido.
     */
    private function cliente(array $cliente, ?string $email): Cliente
    {
        $dados = array_filter([
            'nome' => $cliente['nome'],
            'whatsapp' => $cliente['whatsapp'] ?? null,
            'curso' => $cliente['curso'] ?? null,
            'periodo' => $cliente['periodo'] ?? null,
        ], fn ($v) => filled($v));

        return $email === null
            ? Cliente::create($dados + ['email' => null])
            : Cliente::query()->updateOrCreate(['email' => $email], $dados);
    }

    private function email(array $cliente): ?string
    {
        return filled($cliente['email'] ?? null) ? Cliente::normalizarEmail($cliente['email']) : null;
    }

    private function travarCupom(?string $cupom): void
    {
        if ($cupom !== null && trim($cupom) !== '') {
            Cupom::query()->where('codigo', Cupom::normalizarCodigo($cupom))->lockForUpdate()->first();
        }
    }
}
