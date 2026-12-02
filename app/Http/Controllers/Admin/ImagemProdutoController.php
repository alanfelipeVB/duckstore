<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ImagemProduto;
use App\Models\Produto;
use App\Support\Imagens;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Fotos do produto: envio de várias de uma vez, cor (opcional), ordem e exclusão.
 * Cada foto vira duas imagens WebP: grande (página do produto) e miniatura (vitrine).
 */
class ImagemProdutoController extends Controller
{
    private const GRANDE = 1400;

    private const MINIATURA = 500;

    public function __construct(private readonly Imagens $imagens) {}

    public function store(Request $request, Produto $produto): RedirectResponse
    {
        $dados = $request->validateWithBag('fotos', [
            'fotos' => ['required', 'array', 'max:12'],
            'fotos.*' => Imagens::REGRAS,
            'cor' => ['nullable', Rule::in($this->cores($produto))],
        ], [], ['fotos' => 'fotos', 'fotos.*' => 'foto']);

        foreach ($request->file('fotos') as $arquivo) {
            $produto->imagens()->create([
                'cor' => $dados['cor'] ?? null,
                'caminho' => $this->imagens->salvar($arquivo, "produtos/{$produto->id}", self::GRANDE, self::GRANDE),
                'caminho_miniatura' => $this->imagens->salvar($arquivo, "produtos/{$produto->id}", self::MINIATURA, self::MINIATURA, recortar: true),
            ]);
        }

        return $this->voltar($produto, count($request->file('fotos')).' foto(s) enviada(s).');
    }

    public function update(Request $request, Produto $produto, ImagemProduto $imagem): RedirectResponse
    {
        abort_unless($imagem->produto_id === $produto->id, 404);

        $dados = $request->validate(['cor' => ['nullable', Rule::in($this->cores($produto))]]);
        $imagem->update(['cor' => $dados['cor'] ?? null]);

        return $this->voltar($produto, 'Cor da foto atualizada.');
    }

    public function mover(Request $request, Produto $produto, ImagemProduto $imagem): RedirectResponse
    {
        abort_unless($imagem->produto_id === $produto->id, 404);
        $imagem->mover($request->validate(['direcao' => ['required', 'in:cima,baixo']])['direcao']);

        return redirect()->to(route('admin.produtos.edit', $produto).'#fotos');
    }

    public function destroy(Produto $produto, ImagemProduto $imagem): RedirectResponse
    {
        abort_unless($imagem->produto_id === $produto->id, 404);

        $imagem->delete();
        $this->imagens->apagar($imagem->caminho);
        $this->imagens->apagar($imagem->caminho_miniatura);

        return $this->voltar($produto, 'Foto excluída.');
    }

    /** @return list<string> */
    private function cores(Produto $produto): array
    {
        return array_column($produto->opcoes_variacao['cores'] ?? [], 'nome');
    }

    private function voltar(Produto $produto, string $mensagem): RedirectResponse
    {
        return redirect()->to(route('admin.produtos.edit', $produto).'#fotos')->with('sucesso', $mensagem);
    }
}
