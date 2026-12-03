<?php

namespace App\Console\Commands;

use App\Models\Pagamento;
use App\Modulos\Pagamentos\Pagamentos;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Rede de segurança do webhook (RF-PAG-06), a cada 5 minutos: pergunta ao provedor como estão
 * os pagamentos pendentes recentes (PIX e cartão em análise) e as contestações em andamento.
 */
class ConferirPagamentos extends Command
{
    /** Cartão em análise pode levar até 2 dias no MP; PIX expira em 30 min. */
    public const DIAS_PENDENTE = 3;

    /** Prazo longo de uma contestação de cartão. */
    public const DIAS_CONTESTACAO = 180;

    protected $signature = 'pagamentos:conferir';

    protected $description = 'Confere no Mercado Pago os pagamentos pendentes e contestados';

    public function handle(Pagamentos $pagamentos): int
    {
        $conferidos = 0;
        $mudaram = 0;
        $falhas = 0;

        Pagamento::query()
            ->whereNotNull('mp_pagamento_id')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('status', 'pendente')->where('created_at', '>=', now()->subDays(self::DIAS_PENDENTE)))
                ->orWhere(fn ($q) => $q->where('status', 'contestado')->where('created_at', '>=', now()->subDays(self::DIAS_CONTESTACAO))))
            ->with('cobranca')
            ->lazyById(100)
            ->each(function (Pagamento $pagamento) use ($pagamentos, &$conferidos, &$mudaram, &$falhas) {
                try {
                    $antes = $pagamento->status;
                    $conferidos++;
                    $mudaram += $pagamentos->sincronizar($pagamento)->status !== $antes ? 1 : 0;
                } catch (Throwable $e) {
                    $falhas++; // um pagamento com problema não trava os outros
                    Log::warning('Conferência de pagamento falhou', ['pagamento' => $pagamento->id, 'erro' => $e->getMessage()]);
                }
            });

        $this->info("Pagamentos conferidos: {$conferidos}; mudaram: {$mudaram}; falhas: {$falhas}.");

        return self::SUCCESS;
    }
}
