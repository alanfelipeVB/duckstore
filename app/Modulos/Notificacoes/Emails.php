<?php

namespace App\Modulos\Notificacoes;

use App\Jobs\EnviarEmail;
use App\Models\Cobranca;
use App\Models\Email;
use App\Models\Pedido;
use App\Models\Usuario;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Registra e põe na fila os e-mails automáticos (RF-NOT, RNF-16). O envio sai só depois que a transação
 * que causou o e-mail terminar (afterCommit): se ela desfizer, o e-mail não sai.
 */
class Emails
{
    /** E-mail para o cliente da cobrança (encomenda: um por cliente na campanha). */
    public function paraCobranca(string $tipo, Cobranca $cobranca, array $dados = [], ?string $chave = null): ?Email
    {
        $cobranca->loadMissing('cliente');

        return $this->registrar($tipo, (string) $cobranca->cliente?->email, [
            'cobranca_id' => $cobranca->id,
            'campanha_id' => $cobranca->campanha_id,
        ], $dados, $chave);
    }

    /** E-mail sobre um pedido (pronta entrega, reserva confirmada...). */
    public function paraPedido(string $tipo, Pedido $pedido, array $dados = []): ?Email
    {
        return $this->registrar($tipo, (string) $pedido->cliente_email, [
            'pedido_id' => $pedido->id,
            'cobranca_id' => $pedido->cobranca_id,
            'campanha_id' => $pedido->campanha_id,
        ], $dados);
    }

    /** Pagamento aprovado: confirmação de pronta entrega (RF-NOT-01) ou de encomenda (RF-NOT-08). */
    public function pagamentoConfirmado(Cobranca $cobranca): void
    {
        $cobranca->tipo === 'encomenda'
            ? $this->paraCobranca('pagamento_confirmado_encomenda', $cobranca)
            : $this->paraPedido('pagamento_confirmado', $cobranca->pedidos()->firstOrFail());
    }

    /** Alerta de estorno ou contestação para cada admin ativo (RF-NOT-17). */
    public function alertarAdmins(Pedido $pedido, array $dados): void
    {
        foreach (Usuario::query()->ativos()->pluck('email') as $email) {
            $this->registrar('alerta_admin', $email, ['pedido_id' => $pedido->id, 'cobranca_id' => $pedido->cobranca_id], $dados);
        }
    }

    /** Reenvio pelo painel: um registro novo, com o admin que pediu. */
    public function reenviar(Email $email): Email
    {
        return $this->registrar($email->tipo, $email->destinatario, [
            'pedido_id' => $email->pedido_id,
            'cobranca_id' => $email->cobranca_id,
            'campanha_id' => $email->campanha_id,
            'usuario_id' => auth()->id(),
        ], $email->dados ?? []);
    }

    /** @param array<string, int|null> $vinculos */
    private function registrar(string $tipo, string $destinatario, array $vinculos, array $dados, ?string $chave = null): ?Email
    {
        $destinatario = mb_strtolower(trim($destinatario));
        if ($destinatario === '' || ! isset(Modelos::TIPOS[$tipo])) {
            return null; // venda manual sem e-mail, por exemplo
        }
        if ($chave !== null && Email::query()->where('chave', $chave)->exists()) {
            return null; // lembrete já enviado
        }

        try {
            $email = Email::create([
                'tipo' => $tipo,
                'destinatario' => $destinatario,
                ...$vinculos,
                'chave' => $chave,
                'dados' => $dados ?: null,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        EnviarEmail::dispatch($email->id)->afterCommit();

        return $email;
    }
}
