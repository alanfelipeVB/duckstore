<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Ordem manual (campo `ordem`) com botões de subir e descer.
 * Um novo registro entra no fim da lista do seu grupo.
 */
trait Ordenavel
{
    public static function bootOrdenavel(): void
    {
        static::creating(function (self $modelo) {
            if (! $modelo->ordem) {
                $modelo->ordem = (int) $modelo->grupoDaOrdem(static::query())->max('ordem') + 1;
            }
        });
    }

    /** Restringe a ordenação a um grupo (ex.: integrantes da mesma diretoria). */
    protected function grupoDaOrdem(Builder $consulta): Builder
    {
        return $consulta;
    }

    public function scopeOrdenados(Builder $consulta): Builder
    {
        return $consulta->orderBy('ordem')->orderBy('id');
    }

    /** Troca de posição com o vizinho de cima ou de baixo. */
    public function mover(string $direcao): void
    {
        $paraCima = $direcao === 'cima';

        $vizinho = $this->grupoDaOrdem(static::query())
            ->where(fn (Builder $q) => $q
                ->where('ordem', $paraCima ? '<' : '>', $this->ordem)
                ->orWhere(fn (Builder $q) => $q->where('ordem', $this->ordem)->where('id', $paraCima ? '<' : '>', $this->getKey())))
            ->orderBy('ordem', $paraCima ? 'desc' : 'asc')
            ->orderBy('id', $paraCima ? 'desc' : 'asc')
            ->first();

        if (! $vizinho) {
            return;
        }

        DB::transaction(function () use ($vizinho, $paraCima) {
            $minha = $this->ordem;
            $dele = $vizinho->ordem;

            // Em empate, abre espaço para a troca ter efeito.
            if ($minha === $dele) {
                $paraCima ? $minha++ : $dele++;
            }

            // forceFill: `ordem` não é preenchível pelos formulários, só por aqui.
            $this->forceFill(['ordem' => $dele])->save();
            $vizinho->forceFill(['ordem' => $minha])->save();
        });
    }
}
