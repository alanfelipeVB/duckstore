<?php

namespace App\Modulos\Catalogo;

use App\Models\ItemPedido;
use App\Models\Produto;
use App\Models\Variacao;
use Illuminate\Support\Facades\DB;

/**
 * Cria as variações de um produto a partir das listas de tamanhos, cores e modelos (todas as combinações).
 *
 * Ao gerar de novo, preserva o que já existe (preço próprio, ativo/inativo, estoque).
 * Combinações que saíram das listas são excluídas; se tiverem estoque, movimentações ou pedidos, só são desativadas.
 */
class GeradorDeVariacoes
{
    /**
     * @param  list<string>  $tamanhos
     * @param  list<array{nome: string, hex: string}>  $cores
     * @param  list<string>  $modelos
     * @return array{criadas: int, removidas: int, desativadas: int}
     */
    public function gerar(Produto $produto, array $tamanhos, array $cores, array $modelos): array
    {
        $tamanhos = $this->limpar($tamanhos);
        $modelos = $this->limpar($modelos);
        $cores = collect($cores)
            ->map(fn ($c) => ['nome' => trim((string) $c['nome']), 'hex' => strtolower((string) $c['hex'])])
            ->filter(fn ($c) => $c['nome'] !== '')
            ->unique(fn ($c) => mb_strtolower($c['nome']))
            ->values()->all();

        return DB::transaction(function () use ($produto, $tamanhos, $cores, $modelos) {
            $produto->opcoes_variacao = ['tamanhos' => $tamanhos, 'cores' => $cores, 'modelos' => $modelos];
            $produto->save();

            $existentes = $produto->variacoes()->get()->keyBy(fn (Variacao $v) => $v->chave());
            $desejadas = [];
            $ordem = 0;
            $resultado = ['criadas' => 0, 'removidas' => 0, 'desativadas' => 0];

            foreach ($tamanhos ?: [''] as $tamanho) {
                foreach (array_column($cores, 'nome') ?: [''] as $cor) {
                    foreach ($modelos ?: [''] as $modelo) {
                        $ordem++;
                        $chave = Variacao::chaveDe($tamanho, $cor, $modelo);
                        $desejadas[$chave] = true;

                        if ($variacao = $existentes->get($chave)) {
                            // Mantém preço e ativo; atualiza a grafia (ex.: "vinho" → "Vinho") e a posição.
                            $variacao->forceFill(['tamanho' => $tamanho, 'cor' => $cor, 'modelo' => $modelo, 'ordem' => $ordem])->save();
                        } else {
                            $produto->variacoes()->create(['tamanho' => $tamanho, 'cor' => $cor, 'modelo' => $modelo, 'ordem' => $ordem]);
                            $resultado['criadas']++;
                        }
                    }
                }
            }

            foreach ($existentes as $chave => $variacao) {
                if (isset($desejadas[$chave])) {
                    continue;
                }

                // Com estoque ou histórico de movimentações, a variação não pode sumir: só é desativada.
                if ($variacao->estoque_fisico > 0 || $variacao->movimentacoes()->exists() || ItemPedido::query()->where('variacao_id', $variacao->id)->exists()) {
                    if ($variacao->ativo) {
                        $variacao->update(['ativo' => false]);
                        $resultado['desativadas']++;
                    }
                } else {
                    $variacao->delete();
                    $resultado['removidas']++;
                }
            }

            // Fotos de uma cor que deixou de existir passam a valer para todas as cores.
            $nomesCores = array_column($cores, 'nome');
            $produto->imagens()->whereNotNull('cor')->get()
                ->reject(fn ($imagem) => in_array($imagem->cor, $nomesCores, true))
                ->each(fn ($imagem) => $imagem->update(['cor' => null]));

            return $resultado;
        });
    }

    /**
     * "PP, P, M" → ["PP", "P", "M"] (sem vazios nem repetidos).
     *
     * @param  list<string>|string  $valores
     * @return list<string>
     */
    public function limpar(array|string $valores): array
    {
        if (is_string($valores)) {
            $valores = explode(',', $valores);
        }

        return collect($valores)->map(fn ($v) => trim((string) $v))->filter(fn ($v) => $v !== '')
            ->unique(fn ($v) => mb_strtolower($v))->values()->all();
    }
}
