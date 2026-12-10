<?php

namespace App\Modulos\Pagamentos\Gateways;

use App\Models\Cobranca;
use App\Models\Pagamento;
use App\Modulos\Pagamentos\DadosCartao;
use App\Modulos\Pagamentos\FalhaNoGateway;
use App\Modulos\Pagamentos\GatewayPagamento;
use App\Modulos\Pagamentos\RespostaGateway;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Provedor de mentira para desenvolvimento e testes: nada sai da máquina.
 * O PIX fica pendente até alguém usar "Simular aprovação" na página de pagamento.
 * Nunca é usado em produção (ver ConfiguracaoPagamento).
 */
class Simulador implements GatewayPagamento
{
    private const CHAVE = 'simulador.pagamento.';

    public function origem(): string
    {
        return 'simulador';
    }

    public function criarPix(Pagamento $pagamento, Cobranca $cobranca): RespostaGateway
    {
        $id = 'SIM-'.Str::upper(Str::random(12));
        Cache::put(self::CHAVE.$id, 'pendente', now()->addDay());

        return new RespostaGateway(
            id: $id,
            status: 'pendente',
            pixCopiaCola: '00020126SIMULADOR-DUCKSTORE-'.$id.'-NAO-E-UM-PIX-REAL',
        );
    }

    public function pagarCartao(Pagamento $pagamento, Cobranca $cobranca, DadosCartao $cartao): RespostaGateway
    {
        $id = 'SIM-'.Str::upper(Str::random(12));
        $aprovado = $cartao->resultadoSimulado !== 'recusado';
        Cache::put(self::CHAVE.$id, $aprovado ? 'aprovado' : 'recusado', now()->addDay());

        return new RespostaGateway(
            id: $id,
            status: $aprovado ? 'aprovado' : 'recusado',
            motivo: $aprovado ? null : 'Cartão recusado (simulação).',
        );
    }

    public function consultar(string $id): RespostaGateway
    {
        return new RespostaGateway(id: $id, status: Cache::get(self::CHAVE.$id, 'pendente'));
    }

    /** Estorno total; "SIM-FALHA" no id simula o provedor recusando (para testes). */
    public function estornar(string $id, string $idempotencia): RespostaGateway
    {
        if (str_contains($id, 'SIM-FALHA')) {
            throw new FalhaNoGateway('O Mercado Pago não aceitou o estorno (simulação).');
        }
        Cache::put(self::CHAVE.$id, 'estornado', now()->addDay());

        return new RespostaGateway(id: 'SIM-REEMBOLSO-'.Str::upper(Str::random(8)), status: 'estornado');
    }

    /** Usado pela página de pagamento no modo simulador. */
    public function definir(string $id, string $status): void
    {
        Cache::put(self::CHAVE.$id, $status, now()->addDay());
    }
}
