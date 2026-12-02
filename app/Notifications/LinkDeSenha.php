<?php

namespace App\Notifications;

use App\Models\Usuario;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Link para o administrador definir a senha: convite (novo administrador) ou redefinição.
 */
class LinkDeSenha extends Notification
{
    public function __construct(
        #[\SensitiveParameter] public readonly string $token,
        public readonly bool $convite = false,
    ) {}

    /** @return list<string> */
    public function via(object $notificavel): array
    {
        return ['mail'];
    }

    public function toMail(Usuario $usuario): MailMessage
    {
        $url = route('admin.senha.redefinir', array_filter([
            'token' => $this->token,
            'email' => $usuario->email,
            'convite' => $this->convite ? 1 : null,
        ]));

        if ($this->convite) {
            $horas = intdiv((int) config('auth.passwords.convites.expire'), 60);

            return (new MailMessage)
                ->subject('Seu acesso ao painel da DuckStore')
                ->greeting("Olá, {$usuario->nome}!")
                ->line('Você foi cadastrado como administrador do painel da DuckStore.')
                ->line('Clique no botão abaixo para criar a sua senha.')
                ->action('Criar minha senha', $url)
                ->line("Este link vale por {$horas} horas.")
                ->salutation('Quack! Equipe DuckStore');
        }

        $minutos = (int) config('auth.passwords.usuarios.expire');

        return (new MailMessage)
            ->subject('Redefinição de senha · DuckStore')
            ->greeting("Olá, {$usuario->nome}!")
            ->line('Recebemos um pedido para redefinir a sua senha do painel da DuckStore.')
            ->action('Redefinir senha', $url)
            ->line("Este link vale por {$minutos} minutos.")
            ->line('Se você não pediu a redefinição, ignore este e-mail: sua senha continua a mesma.')
            ->salutation('Quack! Equipe DuckStore');
    }
}
