<?php

namespace App\Mail;

use App\Modulos\Notificacoes\ConfiguracaoEmail;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Qualquer um dos e-mails automáticos: o conteúdo vem pronto de Modelos (assunto, view Markdown e dados).
 * Markdown gera a versão HTML (tema vinho "duckstore") e a versão só texto.
 */
class EmailDuckStore extends Mailable
{
    public $theme = 'duckstore';

    /** @param array{assunto: string, view: string, dados: array<string, mixed>} $pacote */
    public function __construct(public readonly array $pacote) {}

    public function envelope(): Envelope
    {
        $configuracao = app(ConfiguracaoEmail::class);
        $responder = $configuracao->responderPara();

        return new Envelope(
            from: new Address($configuracao->enderecoRemetente(), ConfiguracaoEmail::NOME_REMETENTE),
            replyTo: $responder ? [new Address($responder, ConfiguracaoEmail::NOME_REMETENTE)] : [],
            subject: $this->pacote['assunto'],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: $this->pacote['view'], with: $this->pacote['dados']);
    }
}
