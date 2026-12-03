<?php

namespace App\Modulos\Notificacoes;

use App\Models\Campanha;
use App\Models\Cobranca;
use App\Models\Email;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Modulos\Conteudo\Configuracoes;
use App\Support\Dinheiro;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Os 17 e-mails automáticos (RF-NOT-01..17, textos em docs/08-textos-dos-emails.md).
 * Monta assunto e dados de cada um a partir do registro (pedido, cobrança ou campanha), na hora do envio,
 * e gera exemplos para a prévia do painel. As views (resources/views/emails) só recebem arrays.
 */
class Modelos
{
    /** ligado = já sai automaticamente; os outros dependem de telas do M11/M12. */
    public const TIPOS = [
        'pagamento_confirmado' => ['rf' => 'RF-NOT-01', 'rotulo' => 'Pagamento confirmado (pronta entrega)', 'ligado' => true],
        'retirada_registrada' => ['rf' => 'RF-NOT-02', 'rotulo' => 'Retirada registrada', 'ligado' => true],
        'reserva_confirmada' => ['rf' => 'RF-NOT-03', 'rotulo' => 'Reserva confirmada', 'ligado' => true],
        'link_pagamento' => ['rf' => 'RF-NOT-04', 'rotulo' => 'Link de pagamento (Data X)', 'ligado' => true],
        'lembrete_dois_dias' => ['rf' => 'RF-NOT-05', 'rotulo' => 'Lembrete: 2 dias antes', 'ligado' => true],
        'lembrete_ultimo_dia' => ['rf' => 'RF-NOT-06', 'rotulo' => 'Lembrete: último dia', 'ligado' => true],
        'prazo_prorrogado' => ['rf' => 'RF-NOT-07', 'rotulo' => 'Prazo prorrogado', 'ligado' => true],
        'pagamento_confirmado_encomenda' => ['rf' => 'RF-NOT-08', 'rotulo' => 'Pagamento confirmado (encomenda)', 'ligado' => true],
        'reserva_nao_paga' => ['rf' => 'RF-NOT-09', 'rotulo' => 'Reserva não paga', 'ligado' => true],
        'em_producao' => ['rf' => 'RF-NOT-10', 'rotulo' => 'Em produção', 'ligado' => true],
        'pronto_retirada' => ['rf' => 'RF-NOT-11', 'rotulo' => 'Pronto para retirada', 'ligado' => true],
        'campanha_cancelada' => ['rf' => 'RF-NOT-12', 'rotulo' => 'Campanha cancelada', 'ligado' => false],
        'estorno' => ['rf' => 'RF-NOT-13', 'rotulo' => 'Estorno de pagamento', 'ligado' => true],
        'troca_registrada' => ['rf' => 'RF-NOT-14', 'rotulo' => 'Troca registrada', 'ligado' => false],
        'venda_manual' => ['rf' => 'RF-NOT-15', 'rotulo' => 'Venda manual confirmada', 'ligado' => true],
        'pagamento_manual' => ['rf' => 'RF-NOT-16', 'rotulo' => 'Pagamento manual confirmado', 'ligado' => true],
        'alerta_admin' => ['rf' => 'RF-NOT-17', 'rotulo' => 'Alerta ao admin: estorno ou contestação', 'ligado' => true],
    ];

    public function __construct(private readonly Configuracoes $configuracoes) {}

    /** @return array{assunto: string, view: string, dados: array<string, mixed>} */
    public function montar(Email $email): array
    {
        $dados = $this->dados($email);

        return $this->pacote($email->tipo, $dados);
    }

    /** Prévia do painel: mesmo e-mail, com dados de exemplo. */
    public function exemplo(string $tipo): array
    {
        if (! isset(self::TIPOS[$tipo])) {
            throw new InvalidArgumentException("E-mail desconhecido: {$tipo}");
        }

        return $this->pacote($tipo, $this->dadosDeExemplo($tipo));
    }

    private function pacote(string $tipo, array $dados): array
    {
        $assunto = $this->assunto($tipo, $dados);

        return [
            'assunto' => ($dados['teste'] ?? false) ? '[TESTE] '.$assunto : $assunto,
            'view' => 'emails.'.$tipo,
            'dados' => $dados,
        ];
    }

    private function assunto(string $tipo, array $d): string
    {
        $campanha = $d['campanha']['nome'] ?? '';
        $codigo = $d['pedido']['codigo'] ?? '';

        return match ($tipo) {
            'pagamento_confirmado' => "Pagamento confirmado: pedido {$codigo} 🦆",
            'retirada_registrada' => "Retirada confirmada: pedido {$codigo}",
            'reserva_confirmada' => "Reserva confirmada: {$campanha}",
            'link_pagamento' => "Hora de pagar: {$campanha} (até {$d['campanha']['data_y']})",
            'lembrete_dois_dias' => "Faltam 2 dias: pague sua reserva da {$campanha}",
            'lembrete_ultimo_dia' => "Último dia! Sua reserva da {$campanha} vence hoje às {$d['campanha']['hora_y']}",
            'prazo_prorrogado' => "Prazo estendido: pague sua reserva da {$campanha} até {$d['campanha']['data_y']}",
            'pagamento_confirmado_encomenda' => "Pagamento confirmado: {$campanha} 🦆",
            'reserva_nao_paga' => "Sua reserva da {$campanha} foi encerrada",
            'em_producao' => "Suas peças da {$campanha} entraram em produção",
            'pronto_retirada' => "Chegou! Retire suas peças da {$campanha} 🦆",
            'campanha_cancelada' => "A campanha {$campanha} foi cancelada",
            'estorno' => "Pagamento devolvido: pedido {$codigo}",
            'troca_registrada' => "Troca registrada: pedido {$codigo}",
            'venda_manual' => "Compra confirmada: pedido {$codigo} 🦆",
            'pagamento_manual' => "Pagamento confirmado: {$campanha} 🦆",
            'alerta_admin' => '⚠️ '.($d['evento'] === 'contestacao' ? 'Contestação' : 'Estorno')." no pedido {$codigo}",
        };
    }

    // ---- Dados reais --------------------------------------------------------------------------

    private function dados(Email $email): array
    {
        $extra = $email->dados ?? [];
        $pedido = $email->pedido;
        $cobranca = $email->cobranca ?? $pedido?->cobranca;
        $campanha = $email->campanha ?? $cobranca?->campanha ?? $pedido?->campanha;
        $pedido ??= $cobranca?->pedidos()->orderBy('id')->first();

        $base = [
            'teste' => (bool) ($pedido?->teste ?? $cobranca?->teste ?? false),
            'nome' => $this->primeiroNome($pedido?->cliente_nome ?? $cobranca?->cliente?->nome ?? ''),
            'pedido' => $pedido ? $this->pedido($pedido) : null,
            'campanha' => $campanha ? $this->campanha($campanha) : null,
            'link' => $cobranca ? route('loja.pagamento', $cobranca) : null,
            'retirada' => $this->retirada($campanha),
            'contatos' => $this->contatos(),
        ];

        return $base + match ($email->tipo) {
            'pagamento_confirmado', 'pagamento_confirmado_encomenda' => [
                'reservas' => $cobranca ? $this->reservas($cobranca, Pedido::PAGOS) : [],
                'pagamento' => $cobranca ? $this->pagamento($cobranca) : null,
                'atencao' => $cobranca ? $cobranca->pedidos()->where('precisa_atencao', true)->exists() : false,
            ],
            'link_pagamento', 'lembrete_dois_dias', 'lembrete_ultimo_dia', 'prazo_prorrogado' => [
                'reservas' => $this->reservas($cobranca, Pedido::RESERVAS_VALENDO),
                'total' => Dinheiro::formatar($cobranca->valor_centavos),
                'parcelas_maximo' => (int) $this->configuracoes->get('parcelas_maximo'),
            ],
            'reserva_nao_paga' => ['reservas' => $this->reservas($cobranca, ['nao_pago'])],
            'estorno' => ['reservas' => $this->reservas($cobranca, ['estornado']), 'valor' => $this->valorDoPagamento($extra)],
            'alerta_admin' => $this->alerta($pedido, $extra),
            'retirada_registrada' => [
                'retirado_em' => $this->quando($pedido?->retirado_em ?? now()),
                'retirado_por' => $pedido?->retirado_por_nome,
                'prazo_troca' => (int) $this->configuracoes->get('troca_prazo_dias'),
                'encomenda' => $pedido?->tipo === 'encomenda',
            ],
            'campanha_cancelada' => [
                'motivo' => $extra['motivo'] ?? null,
                'situacao' => $extra['situacao'] ?? 'nao_pagou',
                'total' => Dinheiro::formatar((int) ($extra['total_centavos'] ?? $cobranca?->valor_centavos ?? 0)),
            ],
            'troca_registrada' => ['devolvido' => $extra['devolvido'] ?? '', 'recebido' => $extra['recebido'] ?? '', 'data' => $this->quando(now())],
            'venda_manual', 'pagamento_manual' => [
                'reservas' => $cobranca ? $this->reservas($cobranca, Pedido::PAGOS) : [],
                'pagamento' => ['forma' => $extra['forma'] ?? 'pagamento direto à atlética', 'data' => $extra['data'] ?? $this->quando(now()), 'valor' => $cobranca ? Dinheiro::formatar($cobranca->valor_centavos) : null],
                'encomenda' => $pedido?->tipo === 'encomenda',
            ],
            default => [],
        };
    }

    private function pedido(Pedido $pedido): array
    {
        $pedido->loadMissing(['itensPrincipais.pecas', 'cupom']);

        return [
            'codigo' => $pedido->codigo,
            'itens' => $pedido->itensPrincipais->map(fn ($item) => [
                'quantidade' => $item->quantidade,
                'nome' => $item->nome_produto,
                'detalhe' => $item->pecas->isNotEmpty()
                    ? $item->pecas->map(fn ($p) => $p->nome_produto.($p->descricao_variacao ? " ({$p->descricao_variacao})" : ''))->implode(' + ')
                    : $item->descricao_variacao,
                'personalizacao' => $item->personalizacao ?? [],
                'total' => Dinheiro::formatar($item->total_centavos),
            ])->all(),
            'subtotal' => Dinheiro::formatar($pedido->subtotal_centavos),
            'cupom' => $pedido->desconto_cupom_centavos > 0 ? ($pedido->cupom?->codigo ?? 'Cupom') : null,
            'desconto' => Dinheiro::formatar($pedido->desconto_cupom_centavos),
            'desconto_manual' => $pedido->desconto_manual_centavos > 0 ? Dinheiro::formatar($pedido->desconto_manual_centavos) : null,
            'total' => Dinheiro::formatar($pedido->total_centavos),
        ];
    }

    private function reservas(?Cobranca $cobranca, array $status): array
    {
        if ($cobranca === null) {
            return [];
        }

        return $cobranca->pedidos()->whereIn('status', $status)->orderBy('id')->get()
            ->map(fn (Pedido $p) => $this->pedido($p))->all();
    }

    private function campanha(Campanha $campanha): array
    {
        return [
            'nome' => $campanha->nome,
            'data_x' => $this->quando($campanha->data_x),
            'data_y' => $this->quando($campanha->data_y),
            'hora_y' => $campanha->data_y->format('H\hi'),
            'previsao' => $campanha->previsao_entrega,
        ];
    }

    private function retirada(?Campanha $campanha): array
    {
        return [
            'local' => $campanha?->local_retirada ?: $this->configuracoes->get('retirada_local'),
            'horario' => $campanha?->horario_retirada ?: $this->configuracoes->get('retirada_horario'),
        ];
    }

    private function contatos(): array
    {
        return array_filter([
            'Instagram' => $this->configuracoes->get('contato_instagram'),
            'WhatsApp' => $this->configuracoes->get('contato_whatsapp'),
        ]);
    }

    private function pagamento(Cobranca $cobranca): ?array
    {
        $aprovado = $cobranca->pagamentos()->where('status', 'aprovado')->latest('id')->first();
        if ($aprovado === null) {
            return null; // nada a pagar (cupom de 100%)
        }

        return [
            'forma' => $aprovado->rotuloMetodo().($aprovado->parcelas > 1 ? " em {$aprovado->parcelas}x" : ''),
            'data' => $this->quando($aprovado->pago_em ?? $cobranca->paga_em ?? now()),
            'valor' => Dinheiro::formatar($aprovado->valor_bruto_centavos),
        ];
    }

    private function valorDoPagamento(array $extra): ?string
    {
        $pagamento = isset($extra['pagamento_id']) ? Pagamento::find($extra['pagamento_id']) : null;

        return $pagamento ? Dinheiro::formatar($pagamento->valor_bruto_centavos) : null;
    }

    private function alerta(?Pedido $pedido, array $extra): array
    {
        $pagamento = isset($extra['pagamento_id']) ? Pagamento::find($extra['pagamento_id']) : null;

        return [
            'evento' => $extra['evento'] ?? 'estorno',
            'valor' => $pagamento ? Dinheiro::formatar($pagamento->valor_bruto_centavos) : null,
            'forma' => $pagamento?->rotuloMetodo(),
            'mp_id' => $pagamento?->mp_pagamento_id,
            'cliente' => $pedido?->cliente_nome,
            'email' => $pedido?->cliente_email,
            'feito' => $extra['feito'] ?? null,
            'link_painel' => $pedido ? route('admin.pedidos.show', $pedido) : null,
        ];
    }

    private function quando(Carbon $data): string
    {
        return $data->format('d/m').' às '.$data->format('H\hi');
    }

    private function primeiroNome(string $nome): string
    {
        return (string) str(trim($nome))->before(' ') ?: 'tudo bem';
    }

    // ---- Exemplos para a prévia ---------------------------------------------------------------

    private function dadosDeExemplo(string $tipo): array
    {
        $item = fn (string $nome, ?string $detalhe, string $total, array $pers = []) => [
            'quantidade' => 1, 'nome' => $nome, 'detalhe' => $detalhe, 'personalizacao' => $pers, 'total' => $total,
        ];
        $pedido = [
            'codigo' => 'DS-000123',
            'itens' => [
                $item('Moletom Patão', 'M · Vinho', 'R$ 159,90', ['Nome nas costas' => 'Bia']),
                $item('Caneca Patão', null, 'R$ 39,90'),
            ],
            'subtotal' => 'R$ 199,80', 'cupom' => 'PATAO10', 'desconto' => 'R$ 19,98', 'total' => 'R$ 179,82',
        ];
        $segunda = ['codigo' => 'DS-000131', 'itens' => [$item('Jaleco Bordado', 'P · Feminino', 'R$ 189,90', ['Nome bordado no peito' => 'Dra. Bia'])],
            'subtotal' => 'R$ 189,90', 'cupom' => null, 'desconto' => 'R$ 0,00', 'total' => 'R$ 189,90'];
        $amanha = now()->addDays(2)->setTime(23, 59);

        return [
            'teste' => false,
            'nome' => 'Bia',
            'pedido' => $pedido,
            'reservas' => [$pedido, $segunda],
            'campanha' => [
                'nome' => 'Moletons 2027', 'data_x' => $this->quando(now()->addDays(5)->setTime(23, 59)),
                'data_y' => $this->quando($amanha), 'hora_y' => '23h59', 'previsao' => 'fim de março',
            ],
            'link' => url('/pagamento/exemplo'),
            'retirada' => $this->retirada(null),
            'contatos' => $this->contatos(),
            'pagamento' => ['forma' => 'PIX', 'data' => $this->quando(now()), 'valor' => 'R$ 369,72'],
            'atencao' => false,
            'total' => 'R$ 369,72',
            'parcelas_maximo' => (int) $this->configuracoes->get('parcelas_maximo'),
            'valor' => 'R$ 179,82',
            'retirado_em' => $this->quando(now()),
            'retirado_por' => null,
            'prazo_troca' => (int) $this->configuracoes->get('troca_prazo_dias'),
            'encomenda' => in_array($tipo, ['pagamento_manual'], true),
            'motivo' => 'o fornecedor não conseguiu entregar no prazo',
            'situacao' => 'pagou_site',
            'devolvido' => 'Camiseta Oficial · P',
            'recebido' => 'Camiseta Oficial · M',
            'data' => $this->quando(now()),
            'evento' => 'estorno',
            'forma' => 'Cartão de crédito',
            'mp_id' => '1234567890',
            'cliente' => 'Bia Lima',
            'email' => 'bia@exemplo.com',
            'feito' => 'pedido marcado como Estornado; peças devolvidas ao estoque',
            'link_painel' => url('/admin/pedidos'),
        ];
    }

    /** @return Collection<string, array> */
    public static function catalogo(): Collection
    {
        return collect(self::TIPOS);
    }
}
