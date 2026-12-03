<?php

namespace App\Modulos\Notificacoes;

use App\Modulos\Conteudo\Configuracoes;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Mail;

/**
 * Envio pelo SMTP do Brevo com o acesso cadastrado no painel (chave criptografada, RNF-07).
 * Sem acesso cadastrado, usa o envio padrão do .env (no computador local: só grava no log).
 */
class ConfiguracaoEmail
{
    public const NOME_REMETENTE = 'DuckStore – Atlética de Odontologia';

    public function __construct(private readonly Configuracoes $configuracoes) {}

    /** Brevo cadastrado: remetente, usuário e chave. */
    public function configurado(): bool
    {
        return filled($this->configuracoes->get('email_remetente'))
            && filled($this->configuracoes->get('smtp_usuario'))
            && $this->configuracoes->temSegredo('smtp_chave');
    }

    public function mailer(): Mailer
    {
        if (! $this->configurado()) {
            return Mail::mailer();
        }

        config(['mail.mailers.brevo' => [
            'transport' => 'smtp',
            'host' => $this->configuracoes->get('smtp_host') ?: 'smtp-relay.brevo.com',
            'port' => (int) ($this->configuracoes->get('smtp_porta') ?: 587),
            'username' => $this->configuracoes->get('smtp_usuario'),
            'password' => $this->configuracoes->segredo('smtp_chave'),
            'timeout' => 20,
        ]]);
        Mail::purge('brevo'); // a configuração pode ter mudado desde o último envio

        return Mail::mailer('brevo');
    }

    public function enderecoRemetente(): string
    {
        return $this->configuracoes->get('email_remetente') ?: (string) config('mail.from.address');
    }

    /** Respostas vão para o contato da atlética (RF-NOT). */
    public function responderPara(): ?string
    {
        return $this->configuracoes->get('contato_email') ?: null;
    }
}
