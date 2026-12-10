<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Campanha;
use App\Models\Pedido;
use App\Modulos\Campanhas\CancelamentoDeCampanha;
use App\Modulos\Pedidos\Reservas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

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

    /** Situações da lista de reservas (RF-CMP-04): filtro => status dos pedidos. */
    public const FILTROS = [
        'reservado' => ['rotulo' => 'Reservadas', 'status' => ['reservado']],
        'aguardando_pagamento' => ['rotulo' => 'Aguardando pagamento', 'status' => ['aguardando_pagamento']],
        'pagas' => ['rotulo' => 'Pagas', 'status' => Pedido::PAGOS],
        'nao_pago' => ['rotulo' => 'Não pagas', 'status' => ['nao_pago']],
        'cancelado' => ['rotulo' => 'Canceladas', 'status' => ['cancelado', 'estornado']],
    ];

    public function edit(Request $request, Campanha $campanha): View
    {
        $campanha->load(['produtos' => fn ($q) => $q->ordenados()]);
        $filtros = $request->validate([
            'situacao' => ['nullable', Rule::in(array_keys(self::FILTROS))],
            'busca' => ['nullable', 'string', 'max:100'],
        ]);

        $porStatus = $campanha->pedidos()->toBase()->groupBy('status')->selectRaw('status, COUNT(*) AS total')->pluck('total', 'status');
        $contadores = collect(self::FILTROS)->map(fn ($f) => (int) collect($f['status'])->sum(fn ($s) => $porStatus[$s] ?? 0));

        $lista = $campanha->pedidos()
            ->with(['cobranca', 'cliente', 'itensPrincipais'])
            ->when($filtros['situacao'] ?? null, fn ($q, $s) => $q->whereIn('status', self::FILTROS[$s]['status']))
            ->when(trim($filtros['busca'] ?? '') ?: null, function ($q, $busca) {
                $termo = '%'.str_replace(['%', '_'], ['\%', '\_'], $busca).'%';
                $q->where(fn ($q) => $q->where('cliente_nome', 'like', $termo)->orWhere('cliente_email', 'like', $termo)->orWhere('codigo', 'like', $termo));
            })
            ->orderBy('cliente_nome')->orderBy('id')
            ->paginate(50)->withQueryString();

        return view('admin.campanhas.form', [
            'campanha' => $campanha,
            'reservas' => (int) $porStatus->sum(),
            'clientes' => $campanha->cobrancas()->count(),
            'contadores' => $contadores,
            'lista' => $lista,
            'filtros' => $filtros,
        ]);
    }

    /** Adia a Data Y (RN-27); reservas "Não pago" voltam a aceitar pagamento. Auditado. */
    public function prorrogar(Request $request, Campanha $campanha, Reservas $reservas): RedirectResponse
    {
        $dados = $request->validate(['data_y' => ['required', 'date']], [], ['data_y' => 'nova Data Y']);
        $antes = $campanha->data_y;
        $novaData = Carbon::parse($dados['data_y']);

        try {
            $reabertas = DB::transaction(function () use ($campanha, $reservas, $novaData, $antes) {
                $reabertas = $reservas->prorrogar($campanha, $novaData);
                Auditoria::registrar('campanha_prorrogada', $campanha,
                    antes: ['data_y' => $antes->format('Y-m-d H:i')],
                    depois: ['data_y' => $novaData->format('Y-m-d H:i'), 'reservas_reabertas' => $reabertas]);

                return $reabertas;
            });
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['data_y' => $e->getMessage()]);
        }

        return back()->with('sucesso', 'Data Y prorrogada para '.$novaData->format('d/m/Y H:i').'.'
            .($reabertas ? " {$reabertas} reserva(s) não paga(s) voltaram a aceitar pagamento." : ''));
    }

    /** Cancela a campanha (RF-CMP-08): reservas canceladas, estornos e reembolsos pendentes, e-mail a todos. */
    public function cancelar(Request $request, Campanha $campanha, CancelamentoDeCampanha $cancelamento): RedirectResponse
    {
        $dados = $request->validate(['motivo' => ['required', 'string', 'max:180']], [], ['motivo' => 'motivo']);
        $antes = $campanha->status;

        try {
            $resultado = $cancelamento->cancelar($campanha, $dados['motivo']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['cancelar' => $e->getMessage()]);
        }

        Auditoria::registrar('campanha_cancelada', $campanha, antes: ['status' => $antes],
            depois: ['status' => 'cancelada', 'motivo' => $dados['motivo'], ...$resultado]);

        return back()->with('sucesso', "Campanha cancelada: {$resultado['pedidos']} pedido(s) cancelado(s), "
            ."{$resultado['automaticos']} estorno(s) pelo Mercado Pago em andamento e {$resultado['manuais']} reembolso(s) manual(is) pendente(s).");
    }

    public function update(Request $request, Campanha $campanha): RedirectResponse
    {
        // Depois da Data X as datas travam, mas textos, previsão e local/horário de retirada seguem editáveis.
        if (in_array($campanha->status, ['finalizada', 'cancelada'], true)) {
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
