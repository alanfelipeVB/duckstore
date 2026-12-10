<?php

namespace App\Jobs;

use App\Models\Reembolso;
use App\Modulos\Pagamentos\Estornos;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Estorno automático pela fila (campanha cancelada: um por pagamento). Falha do provedor não relança:
 * o reembolso fica "Falhou" e o admin tenta de novo na tela Reembolsos.
 */
class ProcessarReembolso implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $reembolsoId) {}

    public function handle(Estornos $estornos): void
    {
        $reembolso = Reembolso::query()->find($this->reembolsoId);
        if ($reembolso !== null && $reembolso->status === 'pendente') {
            $estornos->processar($reembolso);
        }
    }
}
