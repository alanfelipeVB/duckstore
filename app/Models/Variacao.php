<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Combinação de tamanho, cor e modelo de um produto (texto vazio = não se aplica).
 *
 * @property int $produto_id
 * @property string $tamanho
 * @property string $cor
 * @property string $modelo
 * @property int|null $preco_centavos
 * @property int $estoque_fisico
 * @property int $ordem
 * @property bool $ativo
 */
class Variacao extends Model
{
    use Auditavel;

    protected $table = 'variacoes';

    protected $fillable = ['tamanho', 'cor', 'modelo', 'preco_centavos', 'ordem', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'preco_centavos' => 'integer', 'estoque_fisico' => 'integer'];
    }

    public function auditoriaCamposIgnorados(): array
    {
        return ['created_at', 'updated_at', 'ordem'];
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class)->withTrashed();
    }

    public function movimentacoes(): HasMany
    {
        return $this->hasMany(MovimentacaoEstoque::class);
    }

    public function precoFinal(): int
    {
        return $this->preco_centavos ?? $this->produto->preco_centavos;
    }

    /** Ex.: "M · Vinho · Babylook" (ou "Único"). */
    public function descricao(): string
    {
        $partes = array_filter([$this->tamanho, $this->cor, $this->modelo], fn ($p) => $p !== '');

        return $partes ? implode(' · ', $partes) : 'Único';
    }

    public function chave(): string
    {
        return self::chaveDe($this->tamanho, $this->cor, $this->modelo);
    }

    public static function chaveDe(string $tamanho, string $cor, string $modelo): string
    {
        return mb_strtolower($tamanho.'|'.$cor.'|'.$modelo);
    }
}
