<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Gatilhos (triggers) que impedem UPDATE e DELETE diretos no banco em tabelas de histórico.
 *
 * O Laravel já bloqueia essas operações nos modelos; os gatilhos são uma segunda barreira
 * para alterações feitas por fora do sistema. Se a hospedagem não permitir gatilhos,
 * a migração continua e o problema fica registrado no log.
 */
class Imutabilidade
{
    /** Tabelas totalmente imutáveis: nem UPDATE nem DELETE. */
    public const TABELAS = ['auditoria', 'movimentacoes_estoque', 'historico_status'];

    public static function criarGatilhos(string $tabela): bool
    {
        try {
            foreach (['update' => 'alterados', 'delete' => 'apagados'] as $operacao => $verbo) {
                $nome = self::nomeGatilho($tabela, $operacao);
                DB::unprepared("drop trigger if exists {$nome}");
                DB::unprepared(<<<SQL
                    create trigger {$nome} before {$operacao} on {$tabela}
                    for each row signal sqlstate '45000'
                    set message_text = 'Registros de {$tabela} nao podem ser {$verbo}'
                    SQL);
            }

            return true;
        } catch (Throwable $e) {
            Log::warning("Não foi possível criar os gatilhos de imutabilidade em {$tabela}: {$e->getMessage()}");

            return false;
        }
    }

    public static function removerGatilhos(string $tabela): void
    {
        foreach (['update', 'delete'] as $operacao) {
            try {
                DB::unprepared('drop trigger if exists '.self::nomeGatilho($tabela, $operacao));
            } catch (Throwable) {
                // Sem permissão de gatilho: nada a remover.
            }
        }
    }

    /** Nomes de todos os gatilhos que devem existir (conferidos no teste do backup). */
    public static function gatilhosEsperados(): array
    {
        $nomes = [];
        foreach (self::TABELAS as $tabela) {
            $nomes[] = self::nomeGatilho($tabela, 'update');
            $nomes[] = self::nomeGatilho($tabela, 'delete');
        }

        return $nomes;
    }

    public static function nomeGatilho(string $tabela, string $operacao): string
    {
        return "{$tabela}_bloqueia_{$operacao}";
    }
}
