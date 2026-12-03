<?php

namespace App\Models;

use App\Exceptions\RegistroImutavelException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Entrada ou saída de peças de uma variação. Permanente: erro se corrige com um novo ajuste.
 * Criada só pelo serviço App\Modulos\Estoque\Estoque, que mantém variacoes.estoque_fisico em dia.
 *
 * @property int $variacao_id
 * @property string $tipo
 * @property int $quantidade
 * @property int $estoque_apos
 * @property ?int $pedido_id
 * @property ?int $usuario_id
 * @property ?string $observacao
 */
class MovimentacaoEstoque extends Model
{
    public const UPDATED_AT = null;

    /** Registradas pelo admin na tela de estoque. */
    public const MANUAIS = [
        'entrada' => 'Entrada',
        'ajuste' => 'Ajuste de contagem',
        'perda' => 'Perda/avaria',
    ];

    /** Registradas pelo sistema (pedidos, trocas e estornos, a partir do M8). */
    public const AUTOMATICAS = [
        'venda_online' => 'Venda online',
        'venda_manual' => 'Venda manual',
        'troca_entrada' => 'Troca (devolvida)',
        'troca_saida' => 'Troca (entregue)',
        'devolucao_estorno' => 'Devolução por estorno',
    ];

    protected $table = 'movimentacoes_estoque';

    protected $fillable = ['variacao_id', 'tipo', 'quantidade', 'estoque_apos', 'pedido_id', 'usuario_id', 'observacao'];

    protected function casts(): array
    {
        return ['quantidade' => 'integer', 'estoque_apos' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw RegistroImutavelException::para('A movimentação de estoque'));
        static::deleting(fn () => throw RegistroImutavelException::para('A movimentação de estoque'));
    }

    public static function rotuloDoTipo(string $tipo): string
    {
        return (self::MANUAIS + self::AUTOMATICAS)[$tipo] ?? $tipo;
    }

    public function rotulo(): string
    {
        return self::rotuloDoTipo($this->tipo);
    }

    public function variacao(): BelongsTo
    {
        return $this->belongsTo(Variacao::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }
}
