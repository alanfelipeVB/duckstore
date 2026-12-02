<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Support\Imagens;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BannerController extends Controller
{
    /** Tamanho máximo salvo (px). Computador: proporção sugerida 1920×700; celular: 900×1100. */
    private const DESKTOP = [1920, 1200];

    private const MOBILE = [1000, 1400];

    public function __construct(private readonly Imagens $imagens) {}

    public function index(): View
    {
        return view('admin.banners.index', ['banners' => Banner::query()->ordenados()->get()]);
    }

    public function create(): View
    {
        return view('admin.banners.form', ['banner' => new Banner(['ativo' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $this->validar($request, novo: true);

        $dados['imagem_desktop'] = $this->imagens->salvar($request->file('imagem_desktop'), 'banners', ...self::DESKTOP);
        if ($request->hasFile('imagem_mobile')) {
            $dados['imagem_mobile'] = $this->imagens->salvar($request->file('imagem_mobile'), 'banners', ...self::MOBILE);
        }

        Banner::create($dados);

        return redirect()->route('admin.banners.index')->with('sucesso', 'Banner cadastrado.');
    }

    public function edit(Banner $banner): View
    {
        return view('admin.banners.form', ['banner' => $banner]);
    }

    public function update(Request $request, Banner $banner): RedirectResponse
    {
        $dados = $this->validar($request, novo: false);
        $apagar = [];

        if ($request->hasFile('imagem_desktop')) {
            $apagar[] = $banner->imagem_desktop;
            $dados['imagem_desktop'] = $this->imagens->salvar($request->file('imagem_desktop'), 'banners', ...self::DESKTOP);
        }

        if ($request->hasFile('imagem_mobile')) {
            $apagar[] = $banner->imagem_mobile;
            $dados['imagem_mobile'] = $this->imagens->salvar($request->file('imagem_mobile'), 'banners', ...self::MOBILE);
        } elseif ($request->boolean('remover_imagem_mobile')) {
            $apagar[] = $banner->imagem_mobile;
            $dados['imagem_mobile'] = null;
        }

        $banner->update($dados);
        array_map($this->imagens->apagar(...), $apagar);

        return redirect()->route('admin.banners.index')->with('sucesso', 'Banner atualizado.');
    }

    public function destroy(Banner $banner): RedirectResponse
    {
        $banner->delete();
        $this->imagens->apagar($banner->imagem_desktop);
        $this->imagens->apagar($banner->imagem_mobile);

        return redirect()->route('admin.banners.index')->with('sucesso', 'Banner excluído.');
    }

    public function mover(Request $request, Banner $banner): RedirectResponse
    {
        $banner->mover($request->validate(['direcao' => ['required', 'in:cima,baixo']])['direcao']);

        return back();
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, bool $novo): array
    {
        $dados = $request->validate([
            'titulo' => ['required', 'string', 'max:120'],
            'imagem_desktop' => [$novo ? 'required' : 'nullable', ...Imagens::REGRAS],
            'imagem_mobile' => ['nullable', ...Imagens::REGRAS],
            'link' => ['nullable', 'string', 'max:255', 'regex:#^(https?://|/)#'],
            'inicia_em' => ['nullable', 'date'],
            'termina_em' => ['nullable', 'date', 'after:inicia_em'],
            'ativo' => ['boolean'],
        ], [
            'link.regex' => 'Use um endereço completo (https://...) ou uma página da loja começando com /.',
            'termina_em.after' => 'O fim precisa ser depois do início.',
        ], [
            'titulo' => 'título',
            'imagem_desktop' => 'imagem para computador',
            'imagem_mobile' => 'imagem para celular',
            'inicia_em' => 'início',
            'termina_em' => 'fim',
        ]);

        unset($dados['imagem_desktop'], $dados['imagem_mobile']);
        $dados['ativo'] = $request->boolean('ativo');

        return $dados;
    }
}
