<?php

namespace App\Backup;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\DbDumper\Databases\MySql;

/**
 * Gera o dump do banco usando só PHP (pela conexão do Laravel), sem chamar o programa mysqldump.
 *
 * Motivo: a Hostinger bloqueia proc_open, e o mysqldump precisa dele. O resto do backup
 * (zip criptografado, retenção, avisos) continua com o spatie/laravel-backup.
 *
 * Formato: SQL comum, com cada comando separado por uma linha SEPARADOR. O comando
 * duckstore:testar-backup restaura lendo esses comandos um a um.
 */
class DumperMysqlEmPhp extends MySql
{
    public const SEPARADOR = '-- @@duckstore-fim-de-comando@@';

    private const LINHAS_POR_INSERT = 200;

    public function __construct(private string $conexao = 'mysql')
    {
        parent::__construct();
    }

    public function dumpToFile(string $dumpFile): void
    {
        $db = DB::connection($this->conexao);
        $arquivo = fopen($dumpFile, 'wb');

        if ($arquivo === false) {
            throw new RuntimeException("Não foi possível criar {$dumpFile}.");
        }

        try {
            // Leitura consistente: todas as tabelas vistas no mesmo instante.
            $db->statement('set session transaction isolation level repeatable read');
            $db->beginTransaction();

            $this->escrever($arquivo, '-- DuckStore: backup gerado em '.now()->toIso8601String(), comoComando: false);
            $this->escrever($arquivo, 'set names utf8mb4');
            $this->escrever($arquivo, 'set foreign_key_checks = 0');

            $tabelas = collect($db->select("show full tables where Table_type = 'BASE TABLE'"))
                ->map(fn ($linha) => array_values((array) $linha)[0])
                ->all();

            foreach ($tabelas as $tabela) {
                $this->despejarTabela($db, $arquivo, $tabela);
            }

            // Gatilhos depois dos dados (os de imutabilidade bloqueiam update/delete, não insert).
            foreach ($db->select('show triggers') as $gatilho) {
                $nome = $gatilho->Trigger;
                $criacao = (array) $db->selectOne("show create trigger `{$nome}`");
                $sql = preg_replace('/\sDEFINER=`[^`]*`@`[^`]*`/', '', $criacao['SQL Original Statement']);

                $this->escrever($arquivo, "drop trigger if exists `{$nome}`");
                $this->escrever($arquivo, $sql);
            }

            $this->escrever($arquivo, 'set foreign_key_checks = 1');
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->transactionLevel() > 0) {
                $db->rollBack();
            }

            throw $e;
        } finally {
            fclose($arquivo);
        }
    }

    /** @param resource $arquivo */
    private function despejarTabela(Connection $db, $arquivo, string $tabela): void
    {
        $criacao = (array) $db->selectOne("show create table `{$tabela}`");

        $this->escrever($arquivo, "drop table if exists `{$tabela}`");
        $this->escrever($arquivo, $criacao['Create Table']);

        $colunas = null;
        $pdo = $db->getPdo();
        $lote = [];

        foreach ($db->table($tabela)->orderByRaw('1')->cursor() as $linha) {
            $linha = (array) $linha;
            $colunas ??= '(`'.implode('`, `', array_keys($linha)).'`)';

            $lote[] = '('.implode(', ', array_map(fn ($valor) => match (true) {
                $valor === null => 'NULL',
                is_int($valor) || is_float($valor) => (string) $valor,
                default => $pdo->quote((string) $valor),
            }, $linha)).')';

            if (count($lote) === self::LINHAS_POR_INSERT) {
                $this->escrever($arquivo, "insert into `{$tabela}` {$colunas} values\n".implode(",\n", $lote));
                $lote = [];
            }
        }

        if ($lote !== []) {
            $this->escrever($arquivo, "insert into `{$tabela}` {$colunas} values\n".implode(",\n", $lote));
        }
    }

    /** @param resource $arquivo */
    private function escrever($arquivo, string $texto, bool $comoComando = true): void
    {
        fwrite($arquivo, $texto."\n".($comoComando ? self::SEPARADOR."\n" : ''));
    }
}
