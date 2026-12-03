<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\EmailDuckStore;
use App\Models\Email;
use App\Modulos\Conteudo\Configuracoes;
use App\Modulos\Notificacoes\ConfiguracaoEmail;
use App\Modulos\Notificacoes\Emails;
use App\Modulos\Notificacoes\Modelos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * E-mails automáticos (M10): acesso ao Brevo (chave criptografada, RNF-07), e-mail de teste,
 * prévia dos 17 modelos e registro dos envios com reenvio (RNF-16).
 */
class EmailController extends Controller
{
    public function __construct(
        private readonly Configuracoes $configuracoes,
        private readonly ConfiguracaoEmail $configuracao,
    ) {}

    public function index(Request $request): View
    {
        $filtro = $request->validate(['status' => ['nullable', Rule::in(array_keys(Email::STATUS))]])['status'] ?? null;

        return view('admin.emails.index', [
            'configuracoes' => $this->configuracoes,
            'configurado' => $this->configuracao->configurado(),
            'temChave' => $this->configuracoes->temSegredo('smtp_chave'),
            'modelos' => Modelos::TIPOS,
            'filtro' => $filtro,
            'falhas' => Email::query()->where('status', 'falhou')->count(),
            'envios' => Email::query()->with(['pedido', 'campanha'])
                ->when($filtro, fn ($q, $s) => $q->where('status', $s))
                ->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'email_remetente' => ['nullable', 'email', 'max:190'],
            'smtp_host' => ['required', 'string', 'max:190'],
            'smtp_porta' => ['required', 'integer', Rule::in([25, 465, 587, 2525])],
            'smtp_usuario' => ['nullable', 'string', 'max:190'],
            'smtp_chave' => ['nullable', 'string', 'max:300'],
            'remover_chave' => ['nullable', 'boolean'],
        ], [], [
            'email_remetente' => 'e-mail remetente', 'smtp_host' => 'servidor SMTP', 'smtp_porta' => 'porta',
            'smtp_usuario' => 'usuário SMTP', 'smtp_chave' => 'chave SMTP',
        ]);

        DB::transaction(function () use ($dados, $request) {
            $this->configuracoes->salvar([
                'email_remetente' => $dados['email_remetente'] ?? null,
                'smtp_host' => $dados['smtp_host'],
                'smtp_porta' => (int) $dados['smtp_porta'],
                'smtp_usuario' => $dados['smtp_usuario'] ?? null,
            ]);
            if ($request->boolean('remover_chave')) {
                $this->configuracoes->salvarSegredo('smtp_chave', null);
            } elseif (filled($dados['smtp_chave'] ?? null)) {
                $this->configuracoes->salvarSegredo('smtp_chave', $dados['smtp_chave']);
            }
        });

        $aviso = $this->configuracao->configurado() ? ' Use “Enviar e-mail de teste” para conferir.' : ' Atenção: sem remetente, usuário e chave, os e-mails não saem de verdade.';

        return back()->with('sucesso', 'Configurações de e-mail salvas.'.$aviso);
    }

    /** Envia na hora (fora da fila) para o admin logado, para mostrar o erro se houver. */
    public function teste(Modelos $modelos): RedirectResponse
    {
        $pacote = $modelos->exemplo('reserva_confirmada');
        $pacote['assunto'] = '[Teste de envio] '.$pacote['assunto'];

        try {
            $this->configuracao->mailer()->to(auth()->user()->email)->send(new EmailDuckStore($pacote));
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['teste' => 'O envio falhou: '.mb_substr($e->getMessage(), 0, 300)]);
        }

        return back()->with('sucesso', $this->configuracao->configurado()
            ? 'E-mail de teste enviado para '.auth()->user()->email.'. Confira a caixa de entrada (e o spam).'
            : 'Sem o Brevo configurado, o e-mail de teste foi só gravado no log do servidor.');
    }

    public function previa(string $tipo, Modelos $modelos): Response
    {
        abort_unless(isset(Modelos::TIPOS[$tipo]), 404);

        return response((new EmailDuckStore($modelos->exemplo($tipo)))->render());
    }

    public function reenviar(Email $email, Emails $emails): RedirectResponse
    {
        $novo = $emails->reenviar($email);

        return back()->with('sucesso', $novo ? "E-mail “{$email->rotuloTipo()}” posto na fila para {$email->destinatario}." : 'Não foi possível reenviar este e-mail.');
    }
}
