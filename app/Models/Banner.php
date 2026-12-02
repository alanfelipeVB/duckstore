<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Models\Concerns\Ordenavel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Banner do carrossel da página inicial, com imagem para computador e (opcional) para celular.
 *
 * @property string $titulo
 * @property string $imagem_desktop
 * @property string|null $imagem_mobile
 * @property string|null $link
 * @property int $ordem
 * @property Carbon|null $inicia_em
 * @property Carbon|null $termina_em
 * @property bool $ativo
 */
class Banner extends Model
{
    use Auditavel, Ordenavel;

    protected $fillable = ['titulo', 'imagem_desktop', 'imagem_mobile', 'link', 'inicia_em', 'termina_em', 'ativo'];

    protected function casts(): array
    {
        return [
            'inicia_em' => 'datetime',
            'termina_em' => 'datetime',
            'ativo' => 'boolean',
        ];
    }

    public function auditoriaCamposIgnorados(): array
    {
        return ['created_at', 'updated_at', 'ordem'];
    }

    /** Ativos e dentro do período agendado. */
    public function scopeVisiveis(Builder $consulta): Builder
    {
        $agora = now();

        return $consulta->where('ativo', true)
            ->where(fn (Builder $q) => $q->whereNull('inicia_em')->orWhere('inicia_em', '<=', $agora))
            ->where(fn (Builder $q) => $q->whereNull('termina_em')->orWhere('termina_em', '>', $agora))
            ->ordenados();
    }

    /** Situação para exibir no painel. */
    public function situacao(): string
    {
        return match (true) {
            ! $this->ativo => 'Desativado',
            $this->inicia_em?->isFuture() => 'Agendado',
            $this->termina_em?->isPast() => 'Encerrado',
            default => 'No ar',
        };
    }
}
