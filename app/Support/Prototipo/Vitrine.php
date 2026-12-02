<?php

namespace App\Support\Prototipo;

use Illuminate\Support\Carbon;

/**
 * Dados fictícios do protótipo visual (M2). Nada aqui vai para o banco:
 * serve só para aprovar a identidade da loja. Removido quando a loja real (M6) existir.
 */
class Vitrine
{
    public const CORES = [
        'vinho' => ['nome' => 'Vinho', 'hex' => '#741f35', 'escura' => true],
        'branca' => ['nome' => 'Branca', 'hex' => '#f4f4f5', 'escura' => false],
        'preta' => ['nome' => 'Preta', 'hex' => '#1c1c1f', 'escura' => true],
        'mescla' => ['nome' => 'Cinza mescla', 'hex' => '#9ca3af', 'escura' => false],
        'creme' => ['nome' => 'Off-white', 'hex' => '#f3ead8', 'escura' => false],
    ];

    public static function campanha(): array
    {
        $dataX = Carbon::now()->addDays(9)->setTime(23, 59);

        return [
            'nome' => 'Coleção Jalecos 2027.1',
            'resumo' => 'Jaleco bordado com seu nome e moletom da turma. Reserve agora e pague só depois do fechamento.',
            'data_x' => $dataX,
            'data_y' => $dataX->copy()->addDays(5),
            'previsao' => 'até 30 dias após o fim dos pagamentos',
        ];
    }

    public static function produtos(): array
    {
        return [
            'camiseta-oficial' => [
                'nome' => 'Camiseta Oficial Patão',
                'modelo' => 'estoque',
                'tipo' => 'camiseta',
                'categoria' => 'Camisetas',
                'preco' => 5990,
                'cores' => ['vinho', 'branca', 'preta'],
                'tamanhos' => ['PP' => 4, 'P' => 9, 'M' => 12, 'G' => 6, 'GG' => 2, 'XG' => 0],
                'descricao' => 'Algodão penteado 30.1, estampa do Patão em silk na frente e “Odontologia Afya FIPMoc” nas costas.',
            ],
            'moletom-canguru' => [
                'nome' => 'Moletom Canguru Odonto',
                'modelo' => 'estoque',
                'tipo' => 'moletom',
                'categoria' => 'Moletons',
                'preco' => 15990,
                'cores' => ['vinho', 'mescla'],
                'tamanhos' => ['P' => 3, 'M' => 5, 'G' => 3, 'GG' => 1],
                'descricao' => 'Moletom flanelado com capuz e bolso canguru. Bordado do Patão no peito.',
            ],
            'shorts-treino' => [
                'nome' => 'Shorts de Treino',
                'modelo' => 'estoque',
                'tipo' => 'shorts',
                'categoria' => 'Shorts',
                'preco' => 4990,
                'cores' => ['preta', 'vinho'],
                'tamanhos' => ['P' => 6, 'M' => 8, 'G' => 7, 'GG' => 3],
                'descricao' => 'Tactel leve com elástico e cordão. Pronto para os jogos e para o treino.',
            ],
            'camiseta-calouro' => [
                'nome' => 'Camiseta Calouro 2027',
                'modelo' => 'estoque',
                'tipo' => 'camiseta',
                'categoria' => 'Camisetas',
                'preco' => 5490,
                'cores' => ['branca'],
                'tamanhos' => ['P' => 0, 'M' => 0, 'G' => 0],
                'descricao' => 'Edição da recepção dos calouros.',
            ],
            'jaleco-bordado' => [
                'nome' => 'Jaleco Bordado',
                'modelo' => 'encomenda',
                'tipo' => 'jaleco',
                'categoria' => 'Jalecos',
                'preco' => 18990,
                'cores' => ['branca', 'creme'],
                'tamanhos' => ['PP' => null, 'P' => null, 'M' => null, 'G' => null, 'GG' => null],
                'descricao' => 'Gabardine com elastano, manga longa, bolsos laterais. Bordado do Patão na manga e seu nome no peito.',
                'personalizacao' => [
                    ['rotulo' => 'Nome bordado no peito', 'ajuda' => 'Até 20 caracteres', 'acrescimo' => 1500],
                    ['rotulo' => 'Período', 'ajuda' => 'Ex.: 3º período', 'acrescimo' => 0],
                ],
            ],
            'moletom-turma' => [
                'nome' => 'Moletom da Turma',
                'modelo' => 'encomenda',
                'tipo' => 'moletom',
                'categoria' => 'Moletons',
                'preco' => 16990,
                'cores' => ['vinho', 'preta'],
                'tamanhos' => ['P' => null, 'M' => null, 'G' => null, 'GG' => null],
                'descricao' => 'Moletom com o número da turma nas costas e o Patão no peito.',
            ],
        ];
    }

    public static function kits(): array
    {
        return [
            ['nome' => 'Kit Calouro', 'itens' => 'Camiseta Oficial + Shorts de Treino', 'preco' => 9990, 'de' => 10980, 'pecas' => [['camiseta', 'vinho'], ['shorts', 'preta']]],
            ['nome' => 'Kit Inverno', 'itens' => 'Moletom Canguru + Camiseta Oficial', 'preco' => 19990, 'de' => 21580, 'pecas' => [['moletom', 'mescla'], ['camiseta', 'branca']]],
        ];
    }

    public static function produto(string $slug): array
    {
        return self::produtos()[$slug] ?? abort(404);
    }

    public static function disponivel(array $produto): bool
    {
        return $produto['modelo'] === 'encomenda' || array_sum($produto['tamanhos']) > 0;
    }

    public static function ultimasUnidades(array $produto): bool
    {
        if ($produto['modelo'] === 'encomenda') {
            return false;
        }

        $total = array_sum($produto['tamanhos']);

        return $total > 0 && $total <= 12;
    }

    public static function preco(int $centavos): string
    {
        return 'R$ '.number_format($centavos / 100, 2, ',', '.');
    }

    /** Medidas fictícias (cm) por tipo de peça. */
    public static function medidas(string $tipo): array
    {
        return match ($tipo) {
            'shorts' => ['colunas' => ['Cintura', 'Comprimento'], 'linhas' => ['P' => [70, 42], 'M' => [76, 44], 'G' => [82, 46], 'GG' => [88, 48]]],
            'jaleco' => ['colunas' => ['Busto', 'Comprimento', 'Manga'], 'linhas' => ['PP' => [92, 84, 58], 'P' => [98, 86, 59], 'M' => [104, 88, 60], 'G' => [110, 90, 61], 'GG' => [118, 92, 62]]],
            default => ['colunas' => ['Largura', 'Altura'], 'linhas' => ['PP' => [46, 66], 'P' => [50, 69], 'M' => [53, 72], 'G' => [56, 74], 'GG' => [59, 76], 'XG' => [62, 78]]],
        };
    }
}
