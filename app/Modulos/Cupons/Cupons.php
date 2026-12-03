<?php

namespace App\Modulos\Cupons;

use App\Models\Cupom;
use App\Support\Dinheiro;
use App\Support\Percentual;
use Illuminate\Support\Carbon;

/**
 * Avalia um cupom contra os itens do pedido (RN-43 a RN-47).
 *
 * Ordem das regras: existe/ativo → período → produtos específicos → valor mínimo → limite total
 * → e-mails exclusivos → limite por e-mail. Sem e-mail (prévia do carrinho), as regras de e-mail
 * ficam pendentes e são conferidas no checkout.
 */
class Cupons
{
    public function __construct(private readonly UsoDeCupom $uso) {}

    /**
     * @param  list<array{produto_id: int, subtotal: int}>  $itens  subtotal de cada linha (itens + personalização, antes de juros)
     */
    public function avaliar(?string $codigo, array $itens, ?string $email = null, ?Carbon $agora = null): ResultadoCupom
    {
        $agora ??= now();
        $cupom = Cupom::porCodigo($codigo);

        if (! $cupom || ! $cupom->ativo) {
            return ResultadoCupom::recusado($cupom, 'Cupom não encontrado.');
        }

        if ($cupom->inicia_em && $cupom->inicia_em->isAfter($agora)) {
            return ResultadoCupom::recusado($cupom, 'Este cupom ainda não começou a valer.');
        }

        if ($cupom->termina_em && $cupom->termina_em->isBefore($agora)) {
            return ResultadoCupom::recusado($cupom, 'Este cupom expirou.');
        }

        // RN-46: em cupom restrito a produtos, mínimo e desconto consideram só esses itens.
        $restritoA = $cupom->produtos()->pluck('produtos.id')->all();
        $elegivel = collect($itens)
            ->when($restritoA !== [], fn ($c) => $c->filter(fn ($i) => in_array((int) $i['produto_id'], $restritoA, true)))
            ->sum('subtotal');

        if ($elegivel <= 0) {
            return ResultadoCupom::recusado($cupom, 'Este cupom não vale para os itens do carrinho.');
        }

        if ($cupom->valor_minimo_centavos && $elegivel < $cupom->valor_minimo_centavos) {
            return ResultadoCupom::recusado($cupom, 'Este cupom vale para compras a partir de '.Dinheiro::formatar($cupom->valor_minimo_centavos)
                .($restritoA !== [] ? ' nos produtos da promoção.' : '.'));
        }

        if ($cupom->limite_total !== null && $this->uso->ocupados($cupom) >= $cupom->limite_total) {
            return ResultadoCupom::recusado($cupom, 'Este cupom esgotou.');
        }

        $temRegraDeEmail = $cupom->limite_por_email !== null || $cupom->emails()->exists();
        $email = $email !== null ? mb_strtolower(trim($email)) : null;

        if ($temRegraDeEmail && $email !== null) {
            if ($cupom->emails()->exists() && ! $cupom->emails()->where('email', $email)->exists()) {
                return ResultadoCupom::recusado($cupom, 'Este cupom não vale para o e-mail informado.');
            }

            if ($cupom->limite_por_email !== null && $this->uso->ocupadosPorEmail($cupom, $email) >= $cupom->limite_por_email) {
                return ResultadoCupom::recusado($cupom, 'Você já usou este cupom o máximo de vezes permitido.');
            }
        }

        return new ResultadoCupom(
            cupom: $cupom,
            valido: true,
            desconto: $this->desconto($cupom, $elegivel),
            dependeDoEmail: $temRegraDeEmail && $email === null,
        );
    }

    /** Percentual (meio para cima) ou fixo; nunca maior que o valor elegível (RN-43). */
    public function desconto(Cupom $cupom, int $elegivel): int
    {
        $desconto = $cupom->tipo === 'percentual'
            ? Percentual::aplicar($elegivel, $cupom->valor)
            : $cupom->valor;

        return min($desconto, $elegivel);
    }
}
