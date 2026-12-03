<?php

namespace App\Console\Commands;

use App\Models\Cobranca;
use App\Models\Pedido;
use App\Modulos\Pedidos\StatusDoPedido;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Pedidos de estoque sem pagamento no prazo viram "Expirado" (RN-15). Idempotente.
 * As peças já deixam de contar como reservadas no instante em que o prazo acaba;
 * esta tarefa só atualiza os status para o painel.
 */
class ExpirarPedidos extends Command
{
    protected $signature = 'pedidos:expirar';

    protected $description = 'Marca como expirados os pedidos de estoque não pagos no prazo';

    public function handle(StatusDoPedido $status): int
    {
        $total = 0;

        Cobranca::query()
            ->where('tipo', 'estoque')->where('status', 'pendente')->where('expira_em', '<=', now())
            ->with('pedidos')
            ->each(function (Cobranca $cobranca) use ($status, &$total) {
                DB::transaction(function () use ($cobranca, $status, &$total) {
                    $travada = Cobranca::query()->whereKey($cobranca->id)->lockForUpdate()->first();
                    if ($travada->status !== 'pendente') {
                        return;
                    }
                    $travada->forceFill(['status' => 'expirada'])->save();
                    $cobranca->pedidos->each(fn (Pedido $p) => $status->expirar($p));
                    $total++;
                });
            });

        $this->info("{$total} cobrança(s) expirada(s).");

        return self::SUCCESS;
    }
}
