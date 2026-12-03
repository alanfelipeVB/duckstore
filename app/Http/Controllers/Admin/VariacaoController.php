<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Produto;
use App\Modulos\Catalogo\GeradorDeVariacoes;
use App\Support\Dinheiro;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Variações do produto: gerar combinações (tamanho × cor × modelo) e ajustar preço próprio e ativo.
 * A quantidade em estoque não é editada aqui: só por movimentação (M5).
 */
class VariacaoController extends Controller
{
    public function __construct(private readonly GeradorDeVariacoes $gerador) {}

    public function gerar(Request $request, Produto $produto): RedirectResponse
    {
        abort_if($produto->eh_kit, 404);
        if ($this->travado($produto)) {
            throw ValidationException::withMessages(['tamanhos' => 'A Data X da campanha passou: as variações não mudam mais.'])->errorBag('variacoes');
        }

        $dados = $request->validateWithBag('variacoes', [
            'tamanhos' => ['nullable', 'string', 'max:300'],
            'modelos' => ['nullable', 'string', 'max:300'],
            'cores' => ['array', 'max:20'],
            'cores.*.nome' => ['nullable', 'string', 'max:40'],
            'cores.*.hex' => ['required_with:cores.*.nome', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $tamanhos = $this->gerador->limpar($dados['tamanhos'] ?? '');
        $modelos = $this->gerador->limpar($dados['modelos'] ?? '');
        $cores = collect($dados['cores'] ?? [])->filter(fn ($c) => trim((string) ($c['nome'] ?? '')) !== '')->values()->all();

        foreach ([...$tamanhos, ...$modelos, ...array_column($cores, 'nome')] as $valor) {
            if (mb_strlen($valor) > 40) {
                throw ValidationException::withMessages(['tamanhos' => "“{$valor}” é longo demais."])->errorBag('variacoes');
            }
        }

        $total = max(1, count($tamanhos)) * max(1, count($cores)) * max(1, count($modelos));
        if ($total > 200) {
            throw ValidationException::withMessages(['tamanhos' => "Seriam {$total} combinações. O limite é 200."])->errorBag('variacoes');
        }

        $resultado = $this->gerador->gerar($produto, $tamanhos, $cores, $modelos);

        $mensagem = "Variações atualizadas: {$resultado['criadas']} nova(s), {$resultado['removidas']} removida(s)";
        $mensagem .= $resultado['desativadas'] ? ", {$resultado['desativadas']} desativada(s) por ter estoque ou histórico." : '.';

        return redirect()->to(route('admin.produtos.edit', $produto).'#variacoes')->with('sucesso', $mensagem);
    }

    /** Preço próprio (vazio = preço do produto) e ativo/inativo de cada variação. */
    public function atualizar(Request $request, Produto $produto): RedirectResponse
    {
        abort_if($produto->eh_kit, 404);

        $dados = $request->validateWithBag('variacoes', [
            'variacoes' => ['required', 'array'],
            'variacoes.*.preco' => ['nullable', 'regex:'.Dinheiro::REGEX],
            'variacoes.*.ativo' => ['boolean'],
        ], ['variacoes.*.preco.regex' => 'Informe o preço como 64,90 ou deixe vazio.']);

        DB::transaction(function () use ($produto, $dados) {
            foreach ($produto->variacoes()->get() as $variacao) {
                if (! array_key_exists($variacao->id, $dados['variacoes'])) {
                    continue;
                }

                $linha = $dados['variacoes'][$variacao->id];
                $preco = Dinheiro::paraCentavos($linha['preco'] ?? null);

                $novoPreco = $preco === $produto->preco_centavos ? null : $preco;
                if ($this->travado($produto) && $novoPreco !== $variacao->preco_centavos) {
                    throw ValidationException::withMessages(['variacoes' => 'A Data X da campanha passou: os preços estão travados.'])->errorBag('variacoes');
                }

                $variacao->update([
                    'preco_centavos' => $novoPreco,
                    'ativo' => (bool) ($linha['ativo'] ?? false),
                ]);
            }
        });

        return redirect()->to(route('admin.produtos.edit', $produto).'#variacoes')->with('sucesso', 'Variações salvas.');
    }

    /** RF-CMP-02: depois da Data X, preço e variações da encomenda não mudam. */
    private function travado(Produto $produto): bool
    {
        return $produto->ehEncomenda() && (bool) $produto->campanha?->precosTravados();
    }
}
