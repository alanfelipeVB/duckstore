<?php

namespace App\Console\Commands;

use App\Backup\DumperMysqlEmPhp;
use App\Support\Imutabilidade;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Restaura o backup mais recente num banco SEPARADO e confere se está íntegro.
 *
 * Serve para o teste periódico ("o backup volta mesmo?") e, numa emergência, para recuperar os dados:
 * restaure com --manter e aponte o DB_DATABASE do .env para o banco restaurado.
 * Nunca restaura por cima do banco em uso.
 */
class TestarBackup extends Command
{
    protected $signature = 'duckstore:testar-backup
        {--disco= : Disco de onde ler o backup (padrão: o primeiro destino configurado)}
        {--arquivo= : Caminho do .zip no disco (padrão: o mais recente)}
        {--banco=duckstore_restauracao : Banco onde restaurar}
        {--manter : Não apagar o banco restaurado no final}';

    protected $description = 'Restaura o backup mais recente num banco separado e confere a integridade';

    private const TABELAS_CONFERIDAS = [
        'usuarios', 'configuracoes', 'produtos', 'variacoes', 'imagens_produto', 'campanhas', 'cupons', 'clientes',
        'cobrancas', 'pedidos', 'itens_pedido', 'pagamentos', 'reembolsos', 'trocas', 'emails',
        'movimentacoes_estoque', 'historico_status', 'auditoria',
    ];

    /** Arquivos enviados encontrados no zip (pastas public/ e private/). */
    private int $arquivosNoZip = 0;

    public function handle(): int
    {
        $bancoAtual = config('database.connections.mysql.database');
        $bancoRestauracao = $this->option('banco');

        if ($bancoRestauracao === $bancoAtual) {
            $this->error('O banco de restauração não pode ser o banco em uso.');

            return self::FAILURE;
        }

        $pastaTemporaria = storage_path('app/restauracao-'.Str::random(8));
        $bancoCriadoAqui = false;

        try {
            $bancoCriadoAqui = $this->prepararBanco($bancoRestauracao);

            $zip = $this->baixarBackup($pastaTemporaria);
            $sql = $this->extrairDump($zip, $pastaTemporaria);

            $this->info("Restaurando em \"{$bancoRestauracao}\"…");
            $this->restaurar($sql);

            $ok = $this->conferir($bancoRestauracao);
        } catch (RuntimeException|QueryException $e) {
            $this->error($e->getMessage());
            $ok = false;
        } finally {
            if (is_dir($pastaTemporaria)) {
                (new Filesystem)->deleteDirectory($pastaTemporaria);
            }

            if (! $this->option('manter')) {
                $this->limparBanco($bancoRestauracao, $bancoCriadoAqui);
            }

            DB::purge('restauracao');
        }

        $ok ? $this->info('Backup restaurado e conferido com sucesso.') : $this->error('O teste do backup FALHOU.');

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function baixarBackup(string $pasta): string
    {
        $nomeDisco = $this->option('disco') ?: config('backup.backup.destination.disks')[0];
        $disco = Storage::disk($nomeDisco);

        $arquivo = $this->option('arquivo') ?: collect($disco->allFiles(config('backup.backup.name')))
            ->filter(fn (string $f) => str_ends_with($f, '.zip'))
            ->sortByDesc(fn (string $f) => $disco->lastModified($f))
            ->first();

        if (! $arquivo) {
            throw new RuntimeException("Nenhum backup encontrado no disco \"{$nomeDisco}\".");
        }

        $this->line("Backup: {$nomeDisco}:{$arquivo} (".number_format($disco->size($arquivo) / 1024, 1, ',', '.').' KB)');

        @mkdir($pasta, 0700, true);
        $local = $pasta.'/backup.zip';
        file_put_contents($local, $disco->readStream($arquivo));

        return $local;
    }

    private function extrairDump(string $zipLocal, string $pasta): string
    {
        $zip = new ZipArchive;

        if ($zip->open($zipLocal) !== true) {
            throw new RuntimeException('Não foi possível abrir o arquivo de backup.');
        }

        if ($senha = config('backup.backup.password')) {
            $zip->setPassword($senha);
        }

        $dump = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (str_ends_with($zip->getNameIndex($i), '.sql')) {
                $dump = $zip->getNameIndex($i);
            }
        }

        if (! $dump || ! $zip->extractTo($pasta, $dump)) {
            $zip->close();
            throw new RuntimeException('Não foi possível extrair o banco do backup. A senha (BACKUP_ARCHIVE_PASSWORD) confere?');
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nome = str_replace('\\', '/', $zip->getNameIndex($i));
            // "public/..." no servidor (Linux); no Windows a biblioteca guarda o caminho completo.
            if (preg_match('#(^|/)(public|private)/.+[^/]$#', $nome)) {
                $this->arquivosNoZip++;
            }
        }

        $zip->close();

        return $pasta.'/'.$dump;
    }

    /**
     * Garante que o banco de restauração existe e está vazio. Tenta criá-lo; se a hospedagem não
     * permitir, usa o banco informado em --banco (criado antes no hPanel).
     *
     * @return bool se o banco foi criado por este comando
     */
    private function prepararBanco(string $banco): bool
    {
        $criado = false;

        try {
            $existia = DB::selectOne('select schema_name from information_schema.schemata where schema_name = ?', [$banco]) !== null;
            if (! $existia) {
                DB::statement("create database `{$banco}` character set utf8mb4 collate utf8mb4_unicode_ci");
                $criado = true;
            }
        } catch (QueryException) {
            // Sem permissão para criar bancos (hospedagem compartilhada): segue com o banco informado.
        }

        config(['database.connections.restauracao' => array_merge(config('database.connections.mysql'), ['database' => $banco])]);
        DB::purge('restauracao');

        try {
            DB::connection('restauracao')->getPdo();
        } catch (QueryException|\PDOException) {
            throw new RuntimeException("Não foi possível acessar o banco \"{$banco}\". Crie um banco vazio no hPanel e rode de novo com --banco=NOME_COMPLETO_DO_BANCO.");
        }

        $this->apagarTabelas();

        return $criado;
    }

    /** Executa o dump comando a comando pela conexão do Laravel (sem depender do programa mysql). */
    private function restaurar(string $arquivoSql): void
    {
        $conteudo = file_get_contents($arquivoSql);

        if (! str_contains($conteudo, DumperMysqlEmPhp::SEPARADOR)) {
            throw new RuntimeException('Formato de backup desconhecido (não foi gerado por esta versão da DuckStore).');
        }

        $restauracao = DB::connection('restauracao');

        foreach (explode(DumperMysqlEmPhp::SEPARADOR, $conteudo) as $comando) {
            $comando = trim($comando);

            if ($comando !== '' && ! str_starts_with($comando, '--')) {
                $restauracao->unprepared($comando);
            }
        }
    }

    private function apagarTabelas(): void
    {
        $restauracao = DB::connection('restauracao');
        $restauracao->statement('set foreign_key_checks = 0');

        foreach ($restauracao->select("show full tables where Table_type = 'BASE TABLE'") as $linha) {
            $restauracao->statement('drop table if exists `'.array_values((array) $linha)[0].'`');
        }

        $restauracao->statement('set foreign_key_checks = 1');
    }

    private function limparBanco(string $banco, bool $criadoAqui): void
    {
        try {
            if ($criadoAqui) {
                DB::statement("drop database if exists `{$banco}`");
            } else {
                $this->apagarTabelas(); // banco do hPanel: fica vazio para o próximo teste
            }
        } catch (\Throwable) {
            $this->warn("Não foi possível limpar o banco \"{$banco}\". Ele pode ser esvaziado pelo hPanel.");
        }
    }

    private function conferir(string $banco): bool
    {
        $restaurado = DB::connection('restauracao');

        $linhas = [];
        $ok = true;

        foreach (self::TABELAS_CONFERIDAS as $tabela) {
            $atual = DB::table($tabela)->count();
            $copia = $restaurado->table($tabela)->count();
            // O backup é anterior a agora: a cópia pode ter menos registros, nunca mais.
            $linhas[] = [$tabela, $atual, $copia, $copia <= $atual ? 'OK' : 'ESTRANHO'];
            $ok = $ok && $copia <= $atual;
        }

        $this->table(['Tabela', 'Agora', 'No backup', ''], $linhas);

        // Todo pedido pago tem um pagamento aprovado (online ou manual) na cobrança.
        $pagosSemPagamento = $restaurado->table('pedidos')
            ->whereIn('status', ['pago', 'em_producao', 'pronto_retirada', 'retirado'])
            ->whereNotExists(fn ($q) => $q->from('pagamentos')->whereColumn('pagamentos.cobranca_id', 'pedidos.cobranca_id')->whereIn('pagamentos.status', ['aprovado', 'contestado']))
            ->count();
        $this->line('Pedidos pagos sem pagamento: '.$pagosSemPagamento);
        $ok = $ok && $pagosSemPagamento === 0;

        // Imagens e comprovantes vieram junto (avisa se a loja tem imagens e o zip não).
        $imagens = $restaurado->table('imagens_produto')->count();
        $this->line('Arquivos enviados no backup: '.$this->arquivosNoZip.($imagens > 0 && $this->arquivosNoZip === 0 ? ' (FALTANDO: a loja tem imagens)' : ''));
        $ok = $ok && ! ($imagens > 0 && $this->arquivosNoZip === 0);

        // Gatilhos de proteção vieram junto (avisa, mas não reprova: a hospedagem pode não permitir).
        $gatilhos = collect($restaurado->select('select trigger_name as nome from information_schema.triggers where trigger_schema = ?', [$banco]))
            ->pluck('nome')->map(fn ($n) => strtolower($n))->all();
        $faltando = array_diff(Imutabilidade::gatilhosEsperados(), $gatilhos);
        $this->line('Gatilhos de proteção: '.($faltando === [] ? 'OK' : 'faltando '.implode(', ', $faltando)));

        return $ok;
    }
}
