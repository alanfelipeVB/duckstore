<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Campanha;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Campanhas de encomenda (RF-CMP-01). Nascem em rascunho; publicadas aparecem na loja.
 * Datas viram travadas na Data X (a Data Y só muda por prorrogação, no M9b). Alterações ficam na auditoria.
 */
class CampanhaController extends Controller
{
    public function index(): View
    {
        $campanhas = Campanha::query()
            ->withCount(['produtos', 'pedidos'])
            ->orderByRaw("FIELD(status, 'aberta', 'rascunho', 'em_cobranca') DESC") // as vivas primeiro
            ->orderByDesc('data_x')
            ->get();

        return view('admin.campanhas.index', ['campanhas' => $campanhas]);
    }

    public function create(): View
    {
        $amanha = now()->addDay()->startOfDay();

        return view('admin.campanhas.form', ['campanha' => new Campanha([
            'reservas_abrem_em' => now()->addHour()->startOfHour(),
            'data_x' => $amanha->copy()->addDays(13)->setTime(23, 59), // padrão 23h59 (RN-22)
            'data_y' => $amanha->copy()->addDays(20)->setTime(23, 59),
        ])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $this->validar($request, null);
        $campanha = Campanha::create([...$dados, 'data_y_original' => $dados['data_y']]);

        return redirect()->route('admin.campanhas.edit', $campanha)
            ->with('sucesso', 'Campanha criada como rascunho. Ligue os produtos de encomenda a ela e publique quando estiver pronta.');
    }

    public function edit(Campanha $campanha): View
    {
        $campanha->load(['produtos' => fn ($q) => $q->ordenados()]);

        return view('admin.campanhas.form', [
            'campanha' => $campanha,
            'reservas' => $campanha->pedidos()->count(),
            'clientes' => $campanha->cobrancas()->count(),
            'cobrancas' => $campanha->cobrancas()->with('cliente')->latest('id')->limit(50)->get(),
        ]);
    }

    public function update(Request $request, Campanha $campanha): RedirectResponse
    {
        if (! in_array($campanha->status, ['rascunho', 'aberta'], true)) {
            throw ValidationException::withMessages(['nome' => 'Esta campanha não pode mais ser editada.']);
        }

        $dados = $this->validar($request, $campanha);
        if ($campanha->datasEditaveis()) {
            $dados['data_y_original'] = $dados['data_y'];
        }
        $campanha->update($dados);

        return back()->with('sucesso', 'Campanha salva.');
    }

    public function publicar(Campanha $campanha): RedirectResponse
    {
        if ($campanha->status !== 'rascunho') {
            throw ValidationException::withMessages(['nome' => 'Só campanhas em rascunho podem ser publicadas.']);
        }
        if ($campanha->precosTravados()) {
            throw ValidationException::withMessages(['data_x' => 'A Data X já passou. Ajuste as datas antes de publicar.']);
        }
        if (! $campanha->produtos()->where('ativo', true)->exists()) {
            throw ValidationException::withMessages(['nome' => 'Ligue ao menos um produto de encomenda ativo antes de publicar.']);
        }

        $campanha->forceFill(['status' => 'aberta'])->save();

        return back()->with('sucesso', $campanha->reservasAindaNaoAbriram()
            ? 'Campanha publicada. Ela já aparece na loja; as reservas abrem em '.$campanha->reservas_abrem_em->format('d/m \à\s H:i').'.'
            : 'Campanha publicada: as reservas estão abertas.');
    }

    /** Volta para rascunho (some da loja) enquanto ninguém reservou. */
    public function despublicar(Campanha $campanha): RedirectResponse
    {
        if ($campanha->status !== 'aberta' || $campanha->temReservas()) {
            throw ValidationException::withMessages(['nome' => 'Com reservas feitas, a campanha não pode voltar para rascunho.']);
        }

        $campanha->forceFill(['status' => 'rascunho'])->save();

        return back()->with('sucesso', 'Campanha voltou para rascunho e saiu da loja.');
    }

    public function destroy(Campanha $campanha): RedirectResponse
    {
        if ($campanha->status !== 'rascunho' || $campanha->temReservas() || $campanha->produtos()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['nome' => 'Só dá para excluir rascunho sem produtos e sem reservas.']);
        }

        $campanha->delete();

        return redirect()->route('admin.campanhas.index')->with('sucesso', "Campanha “{$campanha->nome}” excluída.");
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, ?Campanha $campanha): array
    {
        $datas = $campanha === null || $campanha->datasEditaveis();

        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'descricao' => ['nullable', 'string', 'max:3000'],
            'reservas_abrem_em' => $datas ? ['required', 'date'] : ['prohibited'],
            'data_x' => $datas ? ['required', 'date', 'after:reservas_abrem_em', 'after:now'] : ['prohibited'],
            'data_y' => $datas ? ['required', 'date', 'after:data_x'] : ['prohibited'],
            'previsao_entrega' => ['nullable', 'string', 'max:120'],
            'local_retirada' => ['nullable', 'string', 'max:200'],
            'horario_retirada' => ['nullable', 'string', 'max:200'],
        ], [
            'data_x.after' => 'A Data X precisa ser depois da abertura das reservas e no futuro.',
            'data_y.after' => 'A Data Y (fim do pagamento) precisa ser depois da Data X.',
            '*.prohibited' => 'Depois da Data X as datas não mudam aqui (a Data Y é prorrogada na tela da campanha).',
        ], [
            'descricao' => 'descrição',
            'reservas_abrem_em' => 'abertura das reservas',
            'data_x' => 'Data X',
            'data_y' => 'Data Y',
            'previsao_entrega' => 'previsão de entrega',
            'local_retirada' => 'local de retirada',
            'horario_retirada' => 'horário de retirada',
        ]);

        foreach (['reservas_abrem_em', 'data_x', 'data_y'] as $campo) {
            if (isset($dados[$campo])) {
                $dados[$campo] = Carbon::parse($dados[$campo])->startOfMinute();
            }
        }

        return $dados;
    }
}
