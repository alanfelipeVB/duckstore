<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Diretoria;
use App\Models\Integrante;
use App\Support\Imagens;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Página Equipe: diretorias e seus integrantes, com ordem manual.
 */
class EquipeController extends Controller
{
    private const FOTO = 600; // foto quadrada, em px

    public function __construct(private readonly Imagens $imagens) {}

    public function index(): View
    {
        return view('admin.equipe.index', [
            'diretorias' => Diretoria::query()->ordenados()->with('integrantes')->get(),
        ]);
    }

    /* ---------- Diretorias ---------- */

    public function salvarDiretoria(Request $request, ?Diretoria $diretoria = null): RedirectResponse
    {
        $dados = $request->validateWithBag('diretoria', ['nome' => ['required', 'string', 'max:80']], [], ['nome' => 'nome da diretoria']);

        if ($diretoria) {
            $diretoria->update($dados);
        } else {
            Diretoria::create($dados);
        }

        return back()->with('sucesso', $diretoria ? 'Diretoria renomeada.' : "Diretoria “{$dados['nome']}” criada.");
    }

    public function excluirDiretoria(Diretoria $diretoria): RedirectResponse
    {
        if ($diretoria->integrantes()->exists()) {
            throw ValidationException::withMessages(['ativo' => 'Mova ou exclua os integrantes antes de excluir a diretoria.']);
        }

        $diretoria->delete();

        return back()->with('sucesso', 'Diretoria excluída.');
    }

    public function moverDiretoria(Request $request, Diretoria $diretoria): RedirectResponse
    {
        $diretoria->mover($request->validate(['direcao' => ['required', 'in:cima,baixo']])['direcao']);

        return back();
    }

    /* ---------- Integrantes ---------- */

    public function novoIntegrante(Request $request): View
    {
        return view('admin.equipe.integrante', [
            'integrante' => new Integrante(['ativo' => true, 'diretoria_id' => $request->integer('diretoria') ?: null]),
            'diretorias' => Diretoria::query()->ordenados()->pluck('nome', 'id'),
        ]);
    }

    public function criarIntegrante(Request $request): RedirectResponse
    {
        $dados = $this->validarIntegrante($request);

        if ($request->hasFile('foto')) {
            $dados['foto'] = $this->imagens->salvar($request->file('foto'), 'equipe', self::FOTO, self::FOTO, recortar: true);
        }

        Integrante::create($dados);

        return redirect()->route('admin.equipe.index')->with('sucesso', "{$dados['nome']} adicionado(a) à equipe.");
    }

    public function editarIntegrante(Integrante $integrante): View
    {
        return view('admin.equipe.integrante', [
            'integrante' => $integrante,
            'diretorias' => Diretoria::query()->ordenados()->pluck('nome', 'id'),
        ]);
    }

    public function atualizarIntegrante(Request $request, Integrante $integrante): RedirectResponse
    {
        $dados = $this->validarIntegrante($request);
        $fotoAntiga = null;

        if ($request->hasFile('foto')) {
            $fotoAntiga = $integrante->foto;
            $dados['foto'] = $this->imagens->salvar($request->file('foto'), 'equipe', self::FOTO, self::FOTO, recortar: true);
        } elseif ($request->boolean('remover_foto')) {
            $fotoAntiga = $integrante->foto;
            $dados['foto'] = null;
        }

        // Mudou de diretoria: entra no fim da nova.
        if ((int) $dados['diretoria_id'] !== $integrante->diretoria_id) {
            $dados['ordem'] = (int) Integrante::where('diretoria_id', $dados['diretoria_id'])->max('ordem') + 1;
        }

        $integrante->forceFill($dados)->save();
        $this->imagens->apagar($fotoAntiga);

        return redirect()->route('admin.equipe.index')->with('sucesso', 'Integrante atualizado(a).');
    }

    public function excluirIntegrante(Integrante $integrante): RedirectResponse
    {
        $integrante->delete();
        $this->imagens->apagar($integrante->foto);

        return redirect()->route('admin.equipe.index')->with('sucesso', "{$integrante->nome} removido(a) da equipe.");
    }

    public function moverIntegrante(Request $request, Integrante $integrante): RedirectResponse
    {
        $integrante->mover($request->validate(['direcao' => ['required', 'in:cima,baixo']])['direcao']);

        return back();
    }

    /** @return array<string, mixed> */
    private function validarIntegrante(Request $request): array
    {
        $instagram = trim((string) $request->input('instagram'));
        $instagram = preg_replace('#^(https?://)?(www\.)?instagram\.com/#i', '', $instagram);
        $request->merge(['instagram' => $instagram === '' ? null : Str::lower(trim((string) $instagram, "@/ \t"))]);

        $dados = $request->validate([
            'diretoria_id' => ['required', 'exists:diretorias,id'],
            'nome' => ['required', 'string', 'max:120'],
            'cargo' => ['required', 'string', 'max:80'],
            'descricao' => ['nullable', 'string', 'max:500'],
            'instagram' => ['nullable', 'regex:/^[a-z0-9._]{1,30}$/'],
            'foto' => ['nullable', ...Imagens::REGRAS],
            'ativo' => ['boolean'],
        ], [
            'instagram.regex' => 'Informe só o usuário do Instagram (ex.: ana.souza) ou o link do perfil.',
        ], ['diretoria_id' => 'diretoria', 'descricao' => 'descrição']);

        unset($dados['foto']);
        $dados['ativo'] = $request->boolean('ativo');

        return $dados;
    }
}
