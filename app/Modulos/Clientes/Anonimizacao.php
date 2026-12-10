<?php

namespace App\Modulos\Clientes;

use App\Models\Cliente;
use App\Models\Cobranca;
use App\Models\Email;
use App\Models\ItemPedido;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Models\Reembolso;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Anonimizar cliente a pedido (RF-LGP-01, P5): apaga tudo que identifica a pessoa e mantém valores,
 * datas, itens e status para o financeiro. Só com todos os pedidos encerrados e sem reembolso em aberto.
 *
 * Fica de fora o que é imutável por regra (histórico de status e auditoria): desde o M12b o histórico
 * não grava nomes de clientes.
 */
class Anonimizacao
{
    public const NOME = 'Cliente anonimizado';

    /** Pedidos que ainda dependem dos dados do cliente (cobrança, produção ou retirada). */
    public const EM_ANDAMENTO = ['reservado', 'aguardando_pagamento', 'pago', 'em_producao', 'pronto_retirada'];

    /** @return list<string> o que impede a anonimização agora (vazio = pode) */
    public function impedimentos(Cliente $cliente): array
    {
        if ($cliente->anonimizado_em !== null) {
            return ['Este cliente já foi anonimizado.'];
        }

        $impedimentos = Pedido::query()->where('cliente_id', $cliente->id)->whereIn('status', self::EM_ANDAMENTO)->orderBy('id')->get()
            ->map(fn (Pedido $p) => "Pedido {$p->codigo} ainda está “{$p->rotuloStatus()}”.")
            ->all();

        $reembolsos = Reembolso::query()->emAberto()
            ->whereIn('cobranca_id', Cobranca::query()->where('cliente_id', $cliente->id)->select('id'))->count();
        if ($reembolsos > 0) {
            $impedimentos[] = "{$reembolsos} reembolso(s) ainda em aberto.";
        }

        return $impedimentos;
    }

    /** @throws InvalidArgumentException */
    public function anonimizar(Cliente $cliente): void
    {
        DB::transaction(function () use ($cliente) {
            $cliente = Cliente::query()->whereKey($cliente->id)->lockForUpdate()->firstOrFail();
            $impedimentos = $this->impedimentos($cliente);
            if ($impedimentos !== []) {
                throw new InvalidArgumentException(implode(' ', $impedimentos));
            }

            $pedidos = Pedido::query()->where('cliente_id', $cliente->id)->pluck('id');
            $cobrancas = Cobranca::query()->where('cliente_id', $cliente->id)->pluck('id');

            Pedido::query()->whereKey($pedidos)->update([
                'cliente_nome' => self::NOME,
                'cliente_email' => null,
                'cliente_whatsapp' => null,
                'cliente_curso' => null,
                'cliente_periodo' => null,
                'retirado_por_nome' => null,
            ]);

            // Personalização costuma ter nome (bordado): fica o rótulo, sai o valor.
            ItemPedido::query()->whereIn('pedido_id', $pedidos)->whereNotNull('personalizacao')->get()
                ->each(fn (ItemPedido $i) => $i->forceFill([
                    'personalizacao' => array_map(fn () => '[removido]', $i->personalizacao),
                ])->save());

            // Registro de e-mails: destinatário e dados extras.
            Email::query()
                ->where(fn ($q) => $q->whereIn('pedido_id', $pedidos)->orWhereIn('cobranca_id', $cobrancas)
                    ->when($cliente->email, fn ($q, $email) => $q->orWhere('destinatario', $email)))
                ->where('tipo', '!=', 'alerta_admin')
                ->update(['destinatario' => 'anonimizado', 'dados' => null]);

            // Resposta do provedor: dados do pagador e do cartão.
            Pagamento::query()->whereIn('cobranca_id', $cobrancas)->whereNotNull('resposta_mp')->get()
                ->each(fn (Pagamento $p) => $p->forceFill([
                    'resposta_mp' => array_diff_key($p->resposta_mp, array_flip(['payer', 'card', 'additional_info'])),
                ])->save());

            $cliente->forceFill([
                'nome' => self::NOME,
                'email' => null,
                'whatsapp' => null,
                'curso' => null,
                'periodo' => null,
                'whatsapp_autorizado' => false,
                'anonimizado_em' => now(),
            ])->save();
        });
    }
}
