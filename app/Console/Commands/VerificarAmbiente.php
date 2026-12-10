<?php

namespace App\Console\Commands;

use App\Support\Imutabilidade;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Verifica se o servidor atende aos requisitos da DuckStore.
 *
 * Pensado para rodar na Hostinger logo após a primeira publicação:
 * confere versão do PHP, extensões, banco, validações CHECK e
 * se o banco permite criar gatilhos (triggers).
 */
class VerificarAmbiente extends Command
{
    protected $signature = 'duckstore:verificar-ambiente';

    protected $description = 'Verifica se o servidor atende aos requisitos da DuckStore';

    private const TABELA_TESTE = 'zz_verificacao_ambiente';

    /** @var array<int, array{0: string, 1: string, 2: string}> */
    private array $resultados = [];

    private bool $falhaCritica = false;

    public function handle(): int
    {
        $this->verificarPhp();
        $this->verificarExtensoes();
        $this->verificarConfiguracao();
        $this->verificarPastas();

        if ($this->verificarConexaoBanco()) {
            $this->verificarBancoAvancado();
            $this->verificarGatilhosInstalados();
        }

        $this->table(['Item', 'Situação', 'Detalhe'], $this->resultados);

        if ($this->falhaCritica) {
            $this->error('Há itens obrigatórios com falha. Corrija antes de usar o sistema.');

            return self::FAILURE;
        }

        $this->info('Ambiente OK para a DuckStore.');

        return self::SUCCESS;
    }

    private function registrar(string $item, bool $ok, string $detalhe, bool $critico = true): void
    {
        $situacao = $ok ? 'OK' : ($critico ? 'FALHA' : 'AVISO');
        $this->resultados[] = [$item, $situacao, $detalhe];

        if (! $ok && $critico) {
            $this->falhaCritica = true;
        }
    }

    private function verificarPhp(): void
    {
        $this->registrar(
            'PHP 8.3 ou superior',
            version_compare(PHP_VERSION, '8.3.0', '>='),
            'Versão atual: '.PHP_VERSION,
        );
    }

    private function verificarExtensoes(): void
    {
        // bcmath: dinheiro exato (brick/math). gd: imagens em WebP. zip: backup e Excel. curl: Mercado Pago.
        $obrigatorias = ['pdo_mysql', 'mbstring', 'openssl', 'bcmath', 'dom', 'fileinfo', 'zip', 'gd', 'curl'];
        $opcionais = ['intl'];

        foreach ($obrigatorias as $extensao) {
            $this->registrar("Extensão {$extensao}", extension_loaded($extensao), extension_loaded($extensao) ? 'Carregada' : 'Não carregada');
        }

        foreach ($opcionais as $extensao) {
            $this->registrar("Extensão {$extensao}", extension_loaded($extensao), extension_loaded($extensao) ? 'Carregada' : 'Recomendada', critico: false);
        }

    }

    private function verificarConfiguracao(): void
    {
        $this->registrar('Chave da aplicação (APP_KEY)', filled(config('app.key')), filled(config('app.key')) ? 'Definida' : 'Ausente: rode php artisan key:generate');

        $this->registrar('Fuso horário', config('app.timezone') === 'America/Sao_Paulo', 'Atual: '.config('app.timezone'));

        if (app()->environment('production')) {
            $this->registrar('APP_DEBUG desligado em produção', ! config('app.debug'), config('app.debug') ? 'Ligado: expõe detalhes internos' : 'Desligado');
            $this->registrar('APP_URL em https', str_starts_with((string) config('app.url'), 'https://'), (string) config('app.url'));
            $this->registrar('Cookie de sessão só em HTTPS', (bool) config('session.secure'), config('session.secure') ? 'SESSION_SECURE_COOKIE=true' : 'Defina SESSION_SECURE_COOKIE=true');
        }

        if (function_exists('imagewebp')) {
            $this->registrar('GD com suporte a WebP', true, 'Imagens dos produtos convertidas para WebP');
        } else {
            $this->registrar('GD com suporte a WebP', false, 'Sem imagewebp: o envio de imagens vai falhar');
        }

        $this->registrar('Senha do backup', filled(config('backup.backup.password')), filled(config('backup.backup.password')) ? 'Definida (zip criptografado)' : 'Defina BACKUP_ARCHIVE_PASSWORD', critico: app()->environment('production'));
        $this->registrar('Link das imagens (storage:link)', is_link(public_path('storage')) || is_dir(public_path('storage')), 'Rode php artisan storage:link se faltar', critico: false);
    }

    private function verificarPastas(): void
    {
        foreach ([storage_path(), base_path('bootstrap/cache')] as $pasta) {
            $this->registrar('Pasta gravável', is_writable($pasta), $pasta);
        }
    }

    private function verificarConexaoBanco(): bool
    {
        try {
            $versao = DB::selectOne('select version() as versao')->versao;
            $this->registrar('Conexão com o banco', true, 'Servidor: '.$versao);

            return true;
        } catch (Throwable $e) {
            $this->registrar('Conexão com o banco', false, $e->getMessage());

            return false;
        }
    }

    private function verificarBancoAvancado(): void
    {
        $tabela = self::TABELA_TESTE;

        try {
            Schema::dropIfExists($tabela);
            DB::statement("create table {$tabela} (id int primary key, valor int not null, constraint {$tabela}_valor_positivo check (valor > 0)) engine=InnoDB");

            $this->verificarCheck($tabela);
            $this->verificarGatilhos($tabela);
        } catch (Throwable $e) {
            $this->registrar('Criação de tabela de teste', false, $e->getMessage());
        } finally {
            try {
                DB::unprepared("drop trigger if exists {$tabela}_bloqueia_update");
            } catch (Throwable) {
                // Sem permissão de gatilho: nada a remover.
            }
            Schema::dropIfExists($tabela);
        }
    }

    /** Confere se os gatilhos de imutabilidade criados pelas migrações existem neste banco. */
    private function verificarGatilhosInstalados(): void
    {
        try {
            $instalados = collect(DB::select(
                'select trigger_name as nome from information_schema.triggers where trigger_schema = database()'
            ))->pluck('nome')->map(fn ($nome) => strtolower($nome))->all();
        } catch (Throwable $e) {
            $this->registrar('Gatilhos de imutabilidade', false, $e->getMessage(), critico: false);

            return;
        }

        $faltando = array_diff(Imutabilidade::gatilhosEsperados(), $instalados);

        $this->registrar(
            'Gatilhos de imutabilidade',
            $faltando === [],
            $faltando === []
                ? count(Imutabilidade::gatilhosEsperados()).' instalados'
                : 'Faltando: '.implode(', ', $faltando).' (rode as migrações; se persistir, a proteção fica só no Laravel)',
            critico: false,
        );
    }

    private function verificarCheck(string $tabela): void
    {
        try {
            DB::table($tabela)->insert(['id' => 1, 'valor' => -5]);
            $this->registrar('Validações CHECK no banco', false, 'O banco aceitou um valor inválido (versão antiga do MySQL?)', critico: false);
        } catch (Throwable) {
            $this->registrar('Validações CHECK no banco', true, 'Valores inválidos são rejeitados');
        }
    }

    private function verificarGatilhos(string $tabela): void
    {
        try {
            DB::unprepared(<<<SQL
                create trigger {$tabela}_bloqueia_update before update on {$tabela}
                for each row signal sqlstate '45000' set message_text = 'registro imutavel'
                SQL);
        } catch (Throwable $e) {
            $this->registrar(
                'Gatilhos (triggers)',
                false,
                'Não permitidos. A imutabilidade do histórico ficará só no Laravel. ('.str($e->getMessage())->limit(80).')',
                critico: false,
            );

            return;
        }

        DB::table($tabela)->insert(['id' => 1, 'valor' => 10]);

        try {
            DB::table($tabela)->where('id', 1)->update(['valor' => 20]);
            $this->registrar('Gatilhos (triggers)', false, 'Criado, mas não bloqueou a alteração', critico: false);
        } catch (Throwable) {
            $this->registrar('Gatilhos (triggers)', true, 'Permitidos e funcionando: imutabilidade também no banco');
        }
    }
}
