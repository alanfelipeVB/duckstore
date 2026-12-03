<?php

namespace App\Modulos\Pedidos;

use App\Models\Campanha;
use App\Models\Pedido;
use App\Modulos\Notificacoes\Emails;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Operação depois do pagamento (M11): produção e retirada das encomendas (RN-33) e entrega em mãos (RN-42).
 * Cada mudança avisa o cliente por e-mail (RF-NOT-02/10/11) e acompanha o status da campanha.
 */
class Entregas
{
    /** Status da campanha a partir dos quais a produção pode começar (Data Y passou). */
    public const CAMPANHA_PRODUZINDO = ['encerrada', 'em_producao', 'pronta_retirada', 'finalizada'];

    public function __construct(
        private readonly StatusDoPedido $status,
        private readonly Emails $emails,
    ) {}

    /**
     * Move as reservas pagas escolhidas para "Em produção" ou "Pronto para retirada".
     *
     * @param  list<int>  $pedidos
     * @return int quantas mudaram
     *
     * @throws InvalidArgumentException
     */
    public function avancar(Campanha $campanha, string $acao, array $pedidos): int
    {
        if (! in_array($acao, ['em_producao', 'pronto_retirada'], true)) {
            throw new InvalidArgumentException('Ação desconhecida.');
        }
        if (! in_array($campanha->status, self::CAMPANHA_PRODUZINDO, true)) {
            throw new InvalidArgumentException('A produção só começa depois da Data Y, com a campanha encerrada.');
        }

        return DB::transaction(function () use ($campanha, $acao, $pedidos) {
            $mudaram = 0;
            $campanha->pedidos()->whereKey($pedidos)->orderBy('id')->get()->each(function (Pedido $pedido) use ($acao, &$mudaram) {
                $mudou = $acao === 'em_producao' ? $this->status->produzir($pedido) : $this->status->aprontar($pedido);
                if ($mudou) {
                    $mudaram++;
                    $this->emails->paraPedido($acao, $pedido); // RF-NOT-10 / RF-NOT-11
                }
            });

            $this->acompanharCampanha($campanha);

            return $mudaram;
        });
    }

    /** Entrega em mãos, com e-mail de comprovante (RF-NOT-02). */
    public function retirar(Pedido $pedido, ?string $retiradoPorNome): void
    {
        DB::transaction(function () use ($pedido, $retiradoPorNome) {
            $this->status->retirar($pedido, $retiradoPorNome);
            $this->emails->paraPedido('retirada_registrada', $pedido);
            if ($pedido->campanha !== null) {
                $this->acompanharCampanha($pedido->campanha);
            }
        });
    }

    /**
     * A campanha segue o andamento dos pedidos: entrou algum em produção → "Em produção"; algum pronto →
     * "Pronta para retirada"; todos os pagos retirados → "Finalizada".
     */
    private function acompanharCampanha(Campanha $campanha): void
    {
        $campanha = Campanha::query()->whereKey($campanha->id)->lockForUpdate()->firstOrFail();
        $status = $campanha->pedidos()->whereIn('status', Pedido::PAGOS)->pluck('status');

        $novo = match (true) {
            $status->isNotEmpty() && $status->every(fn ($s) => $s === 'retirado') => 'finalizada',
            $status->contains(fn ($s) => in_array($s, ['pronto_retirada', 'retirado'], true)) => 'pronta_retirada',
            $status->contains('em_producao') => 'em_producao',
            default => $campanha->status,
        };

        if ($novo !== $campanha->status && in_array($campanha->status, self::CAMPANHA_PRODUZINDO, true)) {
            $campanha->forceFill(['status' => $novo])->save();
        }
    }
}
