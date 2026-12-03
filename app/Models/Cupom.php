<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Support\Dinheiro;
use App\Support\Percentual;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Cupom de desconto (RN-43 a RN-49). Código único, sem diferenciar maiúsculas.
 *
 * @property string $codigo
 * @property string $tipo
 * @property int $valor
 * @property ?Carbon $inicia_em
 * @property ?Carbon $termina_em
 * @property ?int $limite_total
 * @property ?int $limite_por_email
 * @property ?int $valor_minimo_centavos
 * @property ?string $campanha_promocional
 * @property bool $ativo
 */
class Cupom extends Model
{
    use Auditavel;

    public const TIPOS = ['percentual' => 'Percentual', 'fixo' => 'Valor fixo'];

    protected $table = 'cupons';

    protected $fillable = [
        'codigo', 'tipo', 'valor', 'inicia_em', 'termina_em', 'limite_total', 'limite_por_email',
        'valor_minimo_centavos', 'campanha_promocional', 'ativo',
    ];

    protected function casts(): array
    {
        return [
            'valor' => 'integer',
            'inicia_em' => 'datetime',
            'termina_em' => 'datetime',
            'limite_total' => 'integer',
            'limite_por_email' => 'integer',
            'valor_minimo_centavos' => 'integer',
            'ativo' => 'boolean',
        ];
    }

    public static function normalizarCodigo(?string $codigo): string
    {
        return mb_strtoupper(preg_replace('/\s+/', '', (string) $codigo));
    }

    public static function porCodigo(?string $codigo): ?self
    {
        $codigo = self::normalizarCodigo($codigo);

        return $codigo === '' ? null : static::query()->where('codigo', $codigo)->first();
    }

    public function produtos(): BelongsToMany
    {
        return $this->belongsToMany(Produto::class, 'cupom_produtos')->withTrashed();
    }

    public function emails(): HasMany
    {
        return $this->hasMany(CupomEmail::class);
    }

    public function scopeOrdenados(Builder $consulta): Builder
    {
        return $consulta->orderByDesc('ativo')->orderByDesc('created_at');
    }

    /** "15%" ou "R$ 10,00". */
    public function rotuloValor(): string
    {
        return $this->tipo === 'percentual' ? Percentual::formatar($this->valor) : Dinheiro::formatar($this->valor);
    }

    /** Situação para o painel: Ativo, Agendado, Encerrado ou Inativo. */
    public function situacao(?Carbon $agora = null): string
    {
        $agora ??= now();

        return match (true) {
            ! $this->ativo => 'Inativo',
            $this->inicia_em && $this->inicia_em->isAfter($agora) => 'Agendado',
            $this->termina_em && $this->termina_em->isBefore($agora) => 'Encerrado',
            default => 'Ativo',
        };
    }
}
