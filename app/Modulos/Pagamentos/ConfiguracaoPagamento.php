<?php

namespace App\Modulos\Pagamentos;

use App\Modulos\Conteudo\Configuracoes;
use App\Modulos\Pagamentos\Gateways\MercadoPago;
use App\Modulos\Pagamentos\Gateways\Simulador;

/**
 * Qual provedor atende a loja (RF-CFG-01/02/03).
 *
 * Ambientes: "simulador" (só local e testes, nada sai da máquina), "teste" (sandbox do Mercado Pago)
 * e "producao". Em produção do servidor, o simulador nunca vale: sem credenciais, a loja não vende.
 */
class ConfiguracaoPagamento
{
    public const AMBIENTES = [
        'simulador' => 'Simulador (só no computador de desenvolvimento)',
        'teste' => 'Mercado Pago — teste',
        'producao' => 'Mercado Pago — produção',
    ];

    public function __construct(private readonly Configuracoes $configuracoes) {}

    public function simuladorPermitido(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    public function ambiente(): string
    {
        $ambiente = (string) $this->configuracoes->get('pagamento_ambiente');

        return array_key_exists($ambiente, self::AMBIENTES) ? $ambiente : 'simulador';
    }

    public function usaSimulador(): bool
    {
        return $this->ambiente() === 'simulador';
    }

    /** Faixa "MODO TESTE" e pedidos marcados como teste (RF-LOJ-13, P14). */
    public function modoTeste(): bool
    {
        return $this->ambiente() !== 'producao';
    }

    public function publicKey(): ?string
    {
        return match ($this->ambiente()) {
            'teste' => $this->configuracoes->get('mp_teste_public_key'),
            'producao' => $this->configuracoes->get('mp_producao_public_key'),
            default => null,
        };
    }

    private function accessToken(bool $teste): ?string
    {
        return $this->configuracoes->segredo($teste ? 'mp_teste_access_token' : 'mp_producao_access_token');
    }

    public function pixAtivo(): bool
    {
        return (bool) $this->configuracoes->get('pagamento_pix_ativo');
    }

    public function cartaoAtivo(): bool
    {
        return (bool) $this->configuracoes->get('pagamento_cartao_ativo');
    }

    /** A loja consegue receber agora? (provedor utilizável e ao menos uma forma ativa) */
    public function disponivel(): bool
    {
        if (! $this->pixAtivo() && ! $this->cartaoAtivo()) {
            return false;
        }

        return $this->usaSimulador()
            ? $this->simuladorPermitido()
            : $this->accessToken($this->ambiente() === 'teste') !== null
                && ($this->publicKey() !== null || ! $this->cartaoAtivo());
    }

    /** Provedor atual, para pagamentos novos. */
    public function gateway(): GatewayPagamento
    {
        if (! $this->disponivel()) {
            throw new FalhaNoGateway('O pagamento online está indisponível no momento. Fale com a atlética.');
        }

        return $this->usaSimulador() ? app(Simulador::class) : new MercadoPago($this->accessToken($this->ambiente() === 'teste'));
    }

    /** Provedor que criou um pagamento existente (para consultar a situação dele). */
    public function gatewayDe(string $origem, bool $teste): GatewayPagamento
    {
        if ($origem === 'simulador') {
            if (! $this->simuladorPermitido()) {
                throw new FalhaNoGateway('Pagamento do simulador não pode ser consultado neste servidor.');
            }

            return app(Simulador::class);
        }

        $token = $this->accessToken($teste) ?? throw new FalhaNoGateway('Credenciais do Mercado Pago não configuradas.');

        return new MercadoPago($token);
    }
}
