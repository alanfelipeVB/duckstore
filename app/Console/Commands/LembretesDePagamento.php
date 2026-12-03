<?php

namespace App\Console\Commands;

use App\Models\Campanha;
use App\Models\Cobranca;
use App\Modulos\Notificacoes\Emails;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Lembretes de pagamento das encomendas (RN-28, RF-NOT-05/06): às 9h de dois dias antes da Data Y e às 9h
 * do dia da Data Y (Data Y antes das 9h: 3 horas antes dela). Só para quem ainda não pagou; cada lembrete
 * sai uma vez por Data Y (prorrogou: os lembretes seguem a nova data). Não sai lembrete de um momento
 * anterior ao fechamento ou à prorrogação: o cliente acabou de receber o link ou o aviso do novo prazo.
 */
class LembretesDePagamento extends Command
{
    protected $signature = 'emails:lembretes';

    protected $description = 'Envia os lembretes de pagamento das campanhas em cobrança';

    public const HORA = 9;

    public function handle(Emails $emails): int
    {
        $total = 0;

        Campanha::query()->where('status', 'em_cobranca')->where('data_y', '>', now())->get()
            ->each(function (Campanha $campanha) use ($emails, &$total) {
                $tipo = $this->lembreteDaVez($campanha);
                if ($tipo === null) {
                    return;
                }

                $campanha->cobrancas()->where('status', 'pendente')->get()
                    ->filter(fn (Cobranca $c) => $c->aberta())
                    ->each(function (Cobranca $c) use ($emails, $tipo, $campanha, &$total) {
                        $chave = "{$tipo}:{$c->id}:{$campanha->data_y->timestamp}";
                        $total += $emails->paraCobranca($tipo, $c, chave: $chave) ? 1 : 0;
                    });
            });

        $this->info("Lembretes enviados: {$total}.");

        return self::SUCCESS;
    }

    /** Qual lembrete vale agora, ou null. */
    private function lembreteDaVez(Campanha $campanha): ?string
    {
        [$doisDias, $ultimoDia] = self::momentos($campanha->data_y);
        $referencia = max($campanha->fechada_em ?? $campanha->data_x, $campanha->prorrogada_em ?? $campanha->data_x);

        if (now()->gte($ultimoDia)) {
            return $referencia->lt($ultimoDia) ? 'lembrete_ultimo_dia' : null;
        }
        if (now()->gte($doisDias)) {
            return $referencia->lt($doisDias) ? 'lembrete_dois_dias' : null;
        }

        return null;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public static function momentos(Carbon $dataY): array
    {
        $doisDias = $dataY->copy()->subDays(2)->setTime(self::HORA, 0);
        $noDia = $dataY->copy()->setTime(self::HORA, 0);

        return [$doisDias, $dataY->lte($noDia) ? $dataY->copy()->subHours(3) : $noDia];
    }
}
