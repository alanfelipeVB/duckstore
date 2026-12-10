<?php

namespace App\Listeners;

use App\Models\Usuario;
use App\Modulos\Notificacoes\ConfiguracaoEmail;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\CleanupHasFailed;
use Spatie\Backup\Events\UnhealthyBackupWasFound;
use Throwable;

/**
 * Avisa os admins ativos, pelo e-mail da loja (Brevo), quando o backup falha, quando a limpeza falha
 * ou quando a verificação diária encontra o backup velho ou grande demais.
 */
class AvisarFalhaDeBackup
{
    public function __construct(private readonly ConfiguracaoEmail $email) {}

    public function handle(BackupHasFailed|CleanupHasFailed|UnhealthyBackupWasFound $evento): void
    {
        [$assunto, $detalhe] = match (true) {
            $evento instanceof BackupHasFailed => ['O backup da DuckStore falhou', $evento->exception->getMessage()],
            $evento instanceof CleanupHasFailed => ['A limpeza de backups antigos da DuckStore falhou', $evento->exception->getMessage()],
            default => ['O backup da DuckStore precisa de atenção', $evento->failureMessages->pluck('message')->implode("\n")],
        };

        $texto = "{$assunto}.\n\n".mb_substr($detalhe, 0, 1000)."\n\n"
            .'Abra o painel em Backups para conferir e, se precisar, gere um backup manualmente. '
            .'Detalhes técnicos ficam em storage/logs/laravel.log no servidor.';

        Log::error($assunto.': '.$detalhe);

        foreach (Usuario::query()->ativos()->pluck('email') as $destinatario) {
            try {
                $this->email->mailer()->raw($texto, fn (Message $m) => $m
                    ->to($destinatario)
                    ->from($this->email->enderecoRemetente(), ConfiguracaoEmail::NOME_REMETENTE)
                    ->subject($assunto));
            } catch (Throwable $e) {
                Log::error("Não foi possível avisar {$destinatario} da falha do backup: {$e->getMessage()}");
            }
        }
    }
}
