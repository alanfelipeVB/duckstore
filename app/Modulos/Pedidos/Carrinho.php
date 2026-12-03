<?php

namespace App\Modulos\Pedidos;

use App\Models\CampoPersonalizacao;
use App\Models\Cupom;
use App\Models\ItemKit;
use App\Models\Produto;
use App\Models\Variacao;
use App\Modulos\Catalogo\Vitrine;
use App\Modulos\Cupons\Cupons;
use App\Modulos\Estoque\Estoque;
use App\Modulos\Precificacao\Juros;
use App\Support\Imagens;
use Illuminate\Support\Collection;

/**
 * Confere o carrinho guardado no aparelho do cliente: o navegador só guarda ids e quantidades;
 * nome, preço e disponibilidade vêm sempre daqui (o cliente nunca define preço).
 *
 * O checkout usa a mesma conferência (paraPedido) antes de criar o pedido.
 * Encomenda: sem estoque a conferir; vale a campanha aberta para reservas e a personalização (RN-08).
 */
class Carrinho
{
    public const MAX_ITENS = 30;

    public const MAX_QUANTIDADE = 10;

    /** Limite de um campo de texto de personalização sem limite próprio. */
    public const MAX_TEXTO_PERSONALIZACAO = 60;

    public function __construct(
        private readonly Vitrine $vitrine,
        private readonly Estoque $estoque,
        private readonly Cupons $cupons,
        private readonly Juros $juros,
    ) {}

    /**
     * @param  list<array{produto_id?: mixed, variacao_id?: mixed, pecas?: mixed, quantidade?: mixed}>  $itens
     * @param  ?string  $cupom  código digitado (prévia: regras de e-mail ficam para o checkout)
     * @return array<string, mixed>
     */
    public function conferir(array $itens, ?string $cupom = null, ?string $email = null): array
    {
        return $this->montar($itens, $cupom, $email)['resumo'];
    }

    /**
     * Para o checkout: o mesmo resumo e as linhas válidas com os modelos (produto, variação, peças do kit).
     *
     * @return array{resumo: array<string, mixed>, linhas: list<array<string, mixed>>, variacoes: list<int>}
     */
    public function paraPedido(array $itens, ?string $cupom, ?string $email, bool $manual = false): array
    {
        return $this->montar($itens, $cupom, $email, $manual);
    }

    /**
     * @param  bool  $manual  venda/reserva pelo painel: encomenda aceita reserva até a Data Y (RN-31) e
     *                        cupom com regra por e-mail exige o e-mail (não há checkout depois para confirmar).
     */
    private function montar(array $itens, ?string $cupom, ?string $email, bool $manual = false): array
    {
        $itens = array_slice(array_values($itens), 0, self::MAX_ITENS);
        $produtos = $this->vitrine->consulta()
            ->whereKey(collect($itens)->pluck('produto_id')->filter(fn ($id) => is_numeric($id))->all())
            ->get()->keyBy('id');

        $linhas = [];
        $demanda = []; // variacao_id => peças pedidas no carrinho todo

        foreach ($itens as $i => $item) {
            $linhas[$i] = $this->linha($item, $produtos, $manual);

            // Encomenda é produzida depois: não consome estoque.
            if (($linhas[$i]['tipo'] ?? null) === 'estoque') {
                foreach ($linhas[$i]['_variacoes'] ?? [] as $variacaoId => $quantidade) {
                    $demanda[$variacaoId] = ($demanda[$variacaoId] ?? 0) + $quantidade;
                }
            }
        }

        $this->conferirEstoque($linhas, $demanda);

        $tipos = collect($linhas)->pluck('tipo')->filter()->unique();
        $campanhas = collect($linhas)->pluck('_campanha')->filter()->unique('id');
        $aviso = match (true) {
            $tipos->count() > 1 => 'Pronta entrega e encomenda não podem ir no mesmo carrinho. Remova os itens de um dos tipos.',
            $campanhas->count() > 1 => 'Cada campanha é reservada separadamente. Deixe no carrinho só os itens de uma campanha.',
            default => null,
        };
        $campanha = $campanhas->count() === 1 ? $campanhas->first() : null;

        $internas = $linhas;
        $linhas = array_map(fn (array $linha) => array_filter($linha, fn ($chave) => ! str_starts_with($chave, '_'), ARRAY_FILTER_USE_KEY), $linhas);

        $validas = array_filter($linhas, fn ($l) => $l['ok']);
        $subtotal = array_sum(array_column($validas, 'subtotal'));
        $resultadoCupom = $this->cupom($cupom, $validas, $email, $manual);
        $total = $subtotal - ($resultadoCupom['desconto'] ?? 0);
        $maior = $this->juros->maiorOpcao($total);

        $resumo = [
            'tipo' => $tipos->count() === 1 ? $tipos->first() : null,
            'campanha' => $campanha ? [
                'id' => $campanha->id,
                'nome' => $campanha->nome,
                'data_x' => $campanha->data_x->toIso8601String(),
                'data_y' => $campanha->data_y->toIso8601String(),
            ] : null,
            'itens' => array_values($linhas),
            'subtotal' => $subtotal,
            'desconto' => $resultadoCupom['desconto'] ?? 0,
            'total' => $total,
            'cupom' => $resultadoCupom,
            'parcelamento' => $maior ? ['parcelas' => $maior['parcelas'], 'valor_parcela' => $maior['valor_parcela']] : null,
            'pode_finalizar' => $validas !== [] && count($validas) === count($linhas) && $aviso === null,
            'aviso' => $aviso,
        ];

        return [
            'resumo' => $resumo,
            'linhas' => array_values(array_filter($internas, fn ($l) => $l['ok'])),
            'variacoes' => array_keys($demanda),
        ];
    }

    /** @return ?array{codigo: string, valido: bool, desconto: int, mensagem: ?string, depende_do_email: bool} */
    private function cupom(?string $codigo, array $validas, ?string $email, bool $manual = false): ?array
    {
        if ($codigo === null || trim($codigo) === '') {
            return null;
        }

        $itens = array_map(fn ($l) => ['produto_id' => $l['produto_id'], 'subtotal' => $l['subtotal']], array_values($validas));
        $resultado = $this->cupons->avaliar($codigo, $itens, $email);

        if ($manual && $resultado->valido && $resultado->dependeDoEmail) {
            return [
                'codigo' => Cupom::normalizarCodigo($codigo),
                'valido' => false,
                'desconto' => 0,
                'mensagem' => 'Este cupom tem regra por e-mail: informe o e-mail do cliente.',
                'depende_do_email' => true,
            ];
        }

        return [
            'codigo' => Cupom::normalizarCodigo($codigo),
            'valido' => $resultado->valido,
            'desconto' => $resultado->desconto,
            'mensagem' => $resultado->motivo
                ?? ($resultado->dependeDoEmail ? 'Cupom com regra por e-mail: será confirmado no checkout.' : null),
            'depende_do_email' => $resultado->dependeDoEmail,
        ];
    }

    /** @param Collection<int, Produto> $produtos */
    private function linha(array $item, Collection $produtos, bool $manual = false): array
    {
        $quantidade = filter_var($item['quantidade'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_QUANTIDADE]]);
        $produto = $produtos->get((int) ($item['produto_id'] ?? 0));

        if (! $produto || ! $this->vitrine->visivel($produto)) {
            return $this->erro('Este produto não está mais à venda.');
        }

        $base = [
            'produto_id' => $produto->id,
            'tipo' => $produto->tipo,
            'nome' => $produto->nome,
            'url' => route('loja.produto', $produto->slug),
            'foto' => Imagens::url($this->vitrine->capa($produto)?->caminho_miniatura),
            'quantidade' => $quantidade ?: 1,
        ];

        if ($quantidade === false) {
            return $this->erro('Quantidade inválida (de 1 a '.self::MAX_QUANTIDADE.').', $base);
        }

        if ($manual && $produto->ehEncomenda()) {
            if (! $produto->campanha->aceitaReservaManual()) {
                return $this->erro('Esta campanha não aceita mais reservas (passou da Data Y).', $base);
            }
        } elseif ($produto->ehEncomenda() && ! $produto->campanha->reservasAbertas()) {
            return $this->erro($produto->campanha->reservasAindaNaoAbriram()
                ? 'As reservas desta campanha ainda não abriram.'
                : 'As reservas desta campanha já fecharam.', $base);
        }

        $linha = $produto->eh_kit ? $this->linhaDeKit($produto, $item, $base) : $this->linhaSimples($produto, $item, $base);

        return $linha['ok'] && $produto->ehEncomenda() ? $this->personalizar($linha, $produto, $item, $base) : $linha;
    }

    /**
     * Personalização da encomenda (RF-LOJ-08, RN-08): confere cada campo e soma o acréscimo do produto
     * (uma vez por peça, se algum campo foi preenchido). Valores ficam como "rótulo → valor".
     */
    private function personalizar(array $linha, Produto $produto, array $item, array $base): array
    {
        $enviados = is_array($item['personalizacao'] ?? null) ? $item['personalizacao'] : [];
        $campos = $produto->aceitaPersonalizacao() ? $produto->camposPersonalizacao : collect();
        $valores = [];

        /** @var CampoPersonalizacao $campo */
        foreach ($campos as $campo) {
            $bruto = $enviados[$campo->id] ?? $enviados[(string) $campo->id] ?? '';
            $valor = is_scalar($bruto) ? trim(preg_replace('/[\x00-\x1F\x7F]/u', '', (string) $bruto) ?? '') : '';

            if ($valor === '') {
                if ($campo->obrigatorio) {
                    return $this->erro("Preencha “{$campo->rotulo}” na página do produto.", $base);
                }

                continue;
            }

            if ($campo->tipo === 'numero') {
                if (! preg_match('/^-?\d{1,9}$/', $valor)
                    || ($campo->minimo !== null && (int) $valor < $campo->minimo)
                    || ($campo->maximo !== null && (int) $valor > $campo->maximo)) {
                    return $this->erro("“{$campo->rotulo}” precisa ser um número"
                        .($campo->minimo !== null && $campo->maximo !== null ? " de {$campo->minimo} a {$campo->maximo}" : '').'.', $base);
                }
                $valor = (string) (int) $valor;
            } elseif (mb_strlen($valor) > ($campo->max_caracteres ?: self::MAX_TEXTO_PERSONALIZACAO)) {
                return $this->erro("“{$campo->rotulo}” passou do limite de caracteres.", $base);
            }

            $valores[$campo->rotulo] = $valor;
        }

        $acrescimo = $valores !== [] ? $produto->acrescimo_personalizacao_centavos : 0;
        $unitario = $linha['preco_unitario'] + $acrescimo;

        return [
            ...$linha,
            'preco_unitario' => $unitario,
            'subtotal' => $unitario * $linha['quantidade'],
            'personalizacao' => array_map(fn ($rotulo, $valor) => ['rotulo' => $rotulo, 'valor' => $valor], array_keys($valores), $valores),
            '_acrescimo' => $acrescimo,
            '_personalizacao' => $valores,
            '_campanha' => $produto->campanha,
        ];
    }

    private function linhaSimples(Produto $produto, array $item, array $base): array
    {
        $variacao = $produto->variacoes->firstWhere('id', (int) ($item['variacao_id'] ?? 0));

        if (! $variacao) {
            return $this->erro('Esta opção não está mais disponível. Escolha outra na página do produto.', $base);
        }

        $preco = $variacao->preco_centavos ?? $produto->preco_centavos;
        $fotoDaCor = $variacao->cor !== '' ? $produto->imagens->firstWhere('cor', $variacao->cor) : null;

        return [
            ...$base,
            'ok' => true,
            'erro' => null,
            'detalhe' => $variacao->descricao() === 'Único' ? null : $variacao->descricao(),
            'foto' => $fotoDaCor ? Imagens::url($fotoDaCor->caminho_miniatura) : $base['foto'],
            'preco_unitario' => $preco,
            'subtotal' => $preco * $base['quantidade'],
            '_variacoes' => [$variacao->id => $base['quantidade']],
            '_produto' => $produto,
            '_variacao' => $variacao,
        ];
    }

    /** Peças do kit: uma variação escolhida por unidade de cada peça, na ordem cadastrada. */
    private function linhaDeKit(Produto $kit, array $item, array $base): array
    {
        $esperadas = $kit->itensKit->flatMap(fn (ItemKit $i) => array_fill(0, $i->quantidade, $i->componente))->values();
        $escolhidas = array_values(is_array($item['pecas'] ?? null) ? $item['pecas'] : []);

        if (count($escolhidas) !== $esperadas->count()) {
            return $this->erro('As peças deste kit mudaram. Escolha as opções de novo na página do kit.', $base);
        }

        $detalhes = [];
        $variacoes = [];
        $pecas = [];
        foreach ($esperadas as $i => $componente) {
            /** @var ?Variacao $variacao */
            $variacao = $componente->variacoes->firstWhere('id', (int) $escolhidas[$i]);
            if (! $variacao) {
                return $this->erro("A opção escolhida para {$componente->nome} não está mais disponível.", $base);
            }
            $detalhes[] = $componente->nome.($variacao->descricao() === 'Único' ? '' : ' ('.$variacao->descricao().')');
            $pecas[] = ['produto' => $componente, 'variacao' => $variacao];
            $variacoes[$variacao->id] = ($variacoes[$variacao->id] ?? 0) + $base['quantidade'];
        }

        return [
            ...$base,
            'ok' => true,
            'erro' => null,
            'detalhe' => implode(' + ', $detalhes),
            'preco_unitario' => $kit->preco_centavos,
            'subtotal' => $kit->preco_centavos * $base['quantidade'],
            '_variacoes' => $variacoes,
            '_produto' => $kit,
            '_pecas' => $pecas,
        ];
    }

    /**
     * A mesma variação pode estar em várias linhas (sozinha e dentro de kits): soma tudo antes de comparar.
     *
     * @param  array<int, array<string, mixed>>  $linhas
     * @param  array<int, int>  $demanda
     */
    private function conferirEstoque(array &$linhas, array $demanda): void
    {
        if ($demanda === []) {
            return;
        }

        $faltando = Variacao::query()->whereKey(array_keys($demanda))->get()
            ->filter(fn (Variacao $v) => $this->estoque->disponivel($v) < $demanda[$v->id])
            ->mapWithKeys(fn (Variacao $v) => [$v->id => $this->estoque->disponivel($v)]);

        foreach ($linhas as &$linha) {
            if (! $linha['ok']) {
                continue;
            }
            $problema = array_intersect_key($linha['_variacoes'], $faltando->all());
            if ($problema !== []) {
                $esgotada = collect($problema)->keys()->contains(fn ($id) => $faltando[$id] === 0);
                $linha['ok'] = false;
                $linha['erro'] = $esgotada
                    ? 'Esgotou. Remova do carrinho ou escolha outra opção.'
                    : 'Não temos essa quantidade. Diminua a quantidade.';
            }
        }
    }

    private function erro(string $mensagem, array $base = []): array
    {
        return [
            'produto_id' => null, 'tipo' => null, 'nome' => 'Produto indisponível', 'url' => null, 'foto' => null, 'quantidade' => 1,
            ...$base,
            'ok' => false,
            'erro' => $mensagem,
            'detalhe' => null,
            'preco_unitario' => 0,
            'subtotal' => 0,
        ];
    }
}
