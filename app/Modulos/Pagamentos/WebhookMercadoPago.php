<?php

namespace App\Modulos\Pagamentos;

use App\Models\EventoWebhook;
use App\Models\Pagamento;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Avisos do Mercado Pago (RF-PAG-06, RNF-08), processados na hora (sem fila).
 *
 * O aviso só diz "o pagamento X mudou": a situação é sempre consultada na API do MP, então um aviso
 * repetido, fora de ordem ou forjado não consegue aprovar nada. Cada evento fica em eventos_webhook
 * e só é aplicado uma vez.
 */
class WebhookMercadoPago
{
    public const ORIGEM = 'mercado_pago';

    private const CHAVE_RECUSA = 'webhook.mercado_pago.ultima_recusa';

    public function __construct(private readonly Pagamentos $pagamentos) {}

    /** @throws Throwable erro ao processar (o MP reenvia o aviso mais tarde) */
    public function processar(array $payload, ?string $dataId): EventoWebhook
    {
        $tipo = (string) ($payload['type'] ?? $payload['topic'] ?? '');
        $dataId = filled($dataId) ? (string) $dataId : (string) data_get($payload, 'data.id', '');
        $eventoId = filled($payload['id'] ?? null) ? (string) $payload['id'] : 'sem-id-'.hash('sha256', json_encode($payload));

        $evento = EventoWebhook::query()->createOrFirst(
            ['origem' => self::ORIGEM, 'evento_id' => mb_substr($eventoId, 0, 100)],
            ['tipo' => mb_substr($tipo, 0, 60) ?: null, 'recurso_id' => mb_substr($dataId, 0, 60) ?: null, 'payload' => $payload],
        );

        if ($evento->processado_em !== null) {
            return $evento; // já aplicado
        }

        try {
            $evento->forceFill(['processado_em' => now(), 'resultado' => $this->aplicar($tipo, $dataId), 'erro' => null])->save();
        } catch (Throwable $e) {
            $evento->forceFill(['erro' => mb_substr($e->getMessage(), 0, 500)])->save();
            Log::error('Falha ao processar webhook do Mercado Pago', ['evento' => $evento->id, 'erro' => $e->getMessage()]);

            throw $e;
        }

        return $evento;
    }

    private function aplicar(string $tipo, string $dataId): string
    {
        if ($tipo !== 'payment' || $dataId === '') {
            return 'Ignorado: tipo de aviso não usado pela loja.';
        }

        $pagamento = Pagamento::query()->where('origem', self::ORIGEM)->where('mp_pagamento_id', $dataId)->first();
        if (! $pagamento) {
            return 'Ignorado: pagamento não é de um pedido da DuckStore.';
        }

        $antes = $pagamento->status;
        $pagamento = $this->pagamentos->sincronizar($pagamento);

        return $antes === $pagamento->status
            ? 'Sem mudança: pagamento '.Pagamento::STATUS[$pagamento->status].'.'
            : 'Pagamento '.mb_strtolower(Pagamento::STATUS[$antes].' → '.Pagamento::STATUS[$pagamento->status]).'.';
    }

    /** Aviso recusado (sem segredo ou assinatura errada): não é gravado no banco, só lembrado para o painel. */
    public function registrarRecusa(string $motivo): void
    {
        Cache::put(self::CHAVE_RECUSA, ['em' => now()->toIso8601String(), 'motivo' => $motivo], now()->addDays(30));
        Log::warning('Webhook do Mercado Pago recusado', ['motivo' => $motivo]);
    }

    /** @return array{em: string, motivo: string}|null */
    public function ultimaRecusa(): ?array
    {
        return Cache::get(self::CHAVE_RECUSA);
    }

    public function ultimoEvento(): ?EventoWebhook
    {
        return EventoWebhook::query()->where('origem', self::ORIGEM)->latest('id')->first();
    }
}
