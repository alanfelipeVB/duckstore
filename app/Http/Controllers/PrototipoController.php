<?php

namespace App\Http\Controllers;

use App\Models\Banner;
use App\Models\Diretoria;
use App\Models\Pagina;
use App\Support\Prototipo\Vitrine;
use Illuminate\Contracts\View\View;

/**
 * Protótipo visual do M2, só para aprovação da identidade da loja.
 * Não existe em produção e será removido quando a loja real (M6) estiver pronta.
 */
class PrototipoController extends Controller
{
    public function __construct()
    {
        abort_if(app()->isProduction(), 404);
    }

    public function inicio(): View
    {
        return view('prototipo.inicio', [
            'produtos' => Vitrine::produtos(),
            'kits' => Vitrine::kits(),
            'campanha' => Vitrine::campanha(),
            'banners' => Banner::query()->visiveis()->get(),
        ]);
    }

    public function produto(string $slug): View
    {
        $produto = Vitrine::produto($slug);

        return view('prototipo.produto', [
            'produto' => $produto,
            'campanha' => Vitrine::campanha(),
            'medidas' => Vitrine::medidas($produto['tipo']),
            'relacionados' => collect(Vitrine::produtos())
                ->where('modelo', $produto['modelo'])
                ->except($slug)
                ->take(4)
                ->all(),
        ]);
    }

    public function estados(): View
    {
        return view('prototipo.estados');
    }

    /** Prévia das páginas institucionais com o texto do painel (a página definitiva vem no M6). */
    public function pagina(string $slug): View
    {
        return view('prototipo.pagina', ['pagina' => Pagina::obter($slug)]);
    }

    /** Prévia da página Equipe com os dados do painel (a página definitiva vem no M6). */
    public function equipe(): View
    {
        return view('prototipo.equipe', [
            'diretorias' => Diretoria::query()->ordenados()
                ->with(['integrantes' => fn ($q) => $q->where('ativo', true)])
                ->get()
                ->filter(fn (Diretoria $d) => $d->integrantes->isNotEmpty()),
        ]);
    }
}
