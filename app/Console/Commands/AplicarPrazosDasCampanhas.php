<?php

namespace App\Console\Commands;

use App\Models\Campanha;
use App\Modulos\Pedidos\Reservas;
use Illuminate\Console\Command;

/**
 * Aplica as datas das campanhas (RN-26/RN-27). Idempotente; roda a cada minuto.
 *  - Data X: reservas fecham, viram "Aguardando pagamento" e o link passa a aceitar pagamento;
 *  - Data Y: quem não pagou fica "Não pago" e a campanha é encerrada.
 */
class AplicarPrazosDasCampanhas extends Command
{
    protected $signature = 'campanhas:prazos';

    protected $description = 'Fecha as reservas na Data X e encerra o pagamento na Data Y das campanhas';

    public function handle(Reservas $reservas): int
    {
        $fechadas = Campanha::query()->where('status', 'aberta')->where('data_x', '<=', now())->get()
            ->filter(fn (Campanha $c) => $reservas->fechar($c))->count();

        $encerradas = Campanha::query()->where('status', 'em_cobranca')->where('data_y', '<=', now())->get()
            ->filter(fn (Campanha $c) => $reservas->encerrarPagamento($c))->count();

        $this->info("Campanhas com reservas fechadas: {$fechadas}; com pagamento encerrado: {$encerradas}.");

        return self::SUCCESS;
    }
}
