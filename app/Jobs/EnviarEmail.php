<?php

namespace App\Jobs;

use App\Mail\EmailDuckStore;
use App\Models\Email;
use App\Modulos\Notificacoes\ConfiguracaoEmail;
use App\Modulos\Notificacoes\Modelos;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Envia um e-mail registrado, pela fila, com novas tentativas (RNF-16). */
class EnviarEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> segundos entre as tentativas */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $emailId) {}

    public function handle(Modelos $modelos, ConfiguracaoEmail $configuracao): void
    {
        $email = Email::query()->find($this->emailId);
        if ($email === null || $email->status === 'enviado') {
            return;
        }

        $email->increment('tentativas');

        try {
            $pacote = $modelos->montar($email);
            $configuracao->mailer()->to($email->destinatario)->send(new EmailDuckStore($pacote));
        } catch (Throwable $e) {
            $email->forceFill(['erro' => mb_substr($e->getMessage(), 0, 1000)])->save();

            throw $e;
        }

        $email->forceFill(['status' => 'enviado', 'assunto' => mb_substr($pacote['assunto'], 0, 200), 'enviado_em' => now(), 'erro' => null])->save();
    }

    public function failed(?Throwable $e): void
    {
        Email::query()->whereKey($this->emailId)->update(['status' => 'falhou', 'erro' => mb_substr((string) $e?->getMessage(), 0, 1000)]);
    }
}
