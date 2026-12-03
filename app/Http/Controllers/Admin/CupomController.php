<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Cupom;
use App\Models\Produto;
use App\Modulos\Cupons\UsoDeCupom;
use App\Support\Dinheiro;
use App\Support\Percentual;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Cupons de desconto (RF-CUP-01). Usos (RF-CUP-02) passam a existir com os pedidos (M8). */
class CupomController extends Controller
{
    public function __construct(private readonly UsoDeCupom $uso) {}

    public function index(): View
    {
        return view('admin.cupons.index', [
            'cupons' => Cupom::query()->ordenados()->withCount(['produtos', 'emails'])->get(),
            'uso' => $this->uso,
        ]);
    }

    public function create(): View
    {
        return view('admin.cupons.form', ['cupom' => new Cupom(['tipo' => 'percentual', 'ativo' => true]), ...$this->opcoes()]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$dados, $produtos, $emails] = $this->validar($request);

        DB::transaction(function () use ($dados, $produtos, $emails) {
            $cupom = Cupom::create($dados);
            $this->sincronizar($cupom, $produtos, $emails);
        });

        return redirect()->route('admin.cupons.index')->with('sucesso', "Cupom {$dados['codigo']} criado.");
    }

    public function edit(Cupom $cupom): View
    {
        $cupom->load(['produtos', 'emails']);

        return view('admin.cupons.form', ['cupom' => $cupom, 'usos' => $this->uso->ocupados($cupom), ...$this->opcoes()]);
    }

    public function update(Request $request, Cupom $cupom): RedirectResponse
    {
        [$dados, $produtos, $emails] = $this->validar($request, $cupom);

        DB::transaction(function () use ($cupom, $dados, $produtos, $emails) {
            $cupom->update($dados);
            $this->sincronizar($cupom, $produtos, $emails);
        });

        return redirect()->route('admin.cupons.index')->with('sucesso', "Cupom {$cupom->codigo} salvo.");
    }

    public function destroy(Cupom $cupom): RedirectResponse
    {
        if ($this->uso->foiUsado($cupom)) {
            throw ValidationException::withMessages(['ativo' => 'Este cupom já foi usado em pedidos. Desative-o em vez de excluir.']);
        }

        $cupom->delete();

        return redirect()->route('admin.cupons.index')->with('sucesso', "Cupom {$cupom->codigo} excluído.");
    }

    /** @return array{0: array<string, mixed>, 1: list<int>, 2: list<string>} */
    private function validar(Request $request, ?Cupom $cupom = null): array
    {
        $request->merge([
            'codigo' => Cupom::normalizarCodigo($request->input('codigo')),
            'emails_lista' => $this->listaDeEmails((string) $request->input('emails')),
        ]);
        $percentual = $request->input('tipo') === 'percentual';

        $dados = $request->validate([
            'codigo' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('cupons', 'codigo')->ignore($cupom)],
            'tipo' => ['required', Rule::in(array_keys(Cupom::TIPOS))],
            'valor' => ['required', 'regex:'.($percentual ? Percentual::REGEX : Dinheiro::REGEX)],
            'inicia_em' => ['nullable', 'date'],
            'termina_em' => ['nullable', 'date', 'after:inicia_em'],
            'limite_total' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'limite_por_email' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'valor_minimo' => ['nullable', 'regex:'.Dinheiro::REGEX],
            'campanha_promocional' => ['nullable', 'string', 'max:80'],
            'produtos' => ['array'],
            'produtos.*' => ['integer', Rule::exists('produtos', 'id')->whereNull('deleted_at')],
            'emails_lista' => ['array', 'max:500'],
            'emails_lista.*' => ['email:rfc', 'max:254'],
            'ativo' => ['boolean'],
        ], [
            'codigo.regex' => 'Use só letras, números, hífen e sublinhado (sem espaços nem acentos).',
            'codigo.unique' => 'Já existe um cupom com esse código.',
            'valor.regex' => $percentual ? 'Informe o percentual como 10 ou 12,5.' : 'Informe o valor como 10,00.',
            'valor_minimo.regex' => 'Informe o valor como 100,00.',
            'termina_em.after' => 'O fim precisa ser depois do início.',
            'emails_lista.*.email' => '“:input” não é um e-mail válido.',
        ], [
            'codigo' => 'código',
            'inicia_em' => 'início',
            'termina_em' => 'fim',
            'limite_total' => 'limite total',
            'limite_por_email' => 'limite por e-mail',
            'valor_minimo' => 'valor mínimo',
            'campanha_promocional' => 'campanha promocional',
        ]);

        $valor = $percentual ? Percentual::paraCentesimos($dados['valor']) : Dinheiro::paraCentavos($dados['valor']);
        if ($valor <= 0 || ($percentual && $valor > 10000)) {
            throw ValidationException::withMessages(['valor' => $percentual ? 'O percentual vai de 0,01% a 100%.' : 'O valor precisa ser maior que zero.']);
        }

        return [
            [
                'codigo' => $dados['codigo'],
                'tipo' => $dados['tipo'],
                'valor' => $valor,
                'inicia_em' => $dados['inicia_em'] ?? null,
                'termina_em' => $dados['termina_em'] ?? null,
                'limite_total' => $dados['limite_total'] ?? null,
                'limite_por_email' => $dados['limite_por_email'] ?? null,
                'valor_minimo_centavos' => Dinheiro::paraCentavos($dados['valor_minimo'] ?? null),
                'campanha_promocional' => $dados['campanha_promocional'] ?? null,
                'ativo' => $request->boolean('ativo'),
            ],
            array_map('intval', $dados['produtos'] ?? []),
            $dados['emails_lista'],
        ];
    }

    /** "a@x.com, B@x.com\nc@x.com" → ["a@x.com", "b@x.com", "c@x.com"] (sem repetidos). */
    private function listaDeEmails(string $texto): array
    {
        return collect(preg_split('/[\s,;]+/', mb_strtolower($texto)))->filter()->unique()->values()->all();
    }

    /** Produtos e e-mails ficam em tabelas próprias: a mudança vai para a auditoria do cupom. */
    private function sincronizar(Cupom $cupom, array $produtos, array $emails): void
    {
        $antes = [
            'produtos' => $cupom->produtos()->pluck('produtos.id')->sort()->values()->all(),
            'emails' => $cupom->emails()->orderBy('email')->pluck('email')->all(),
        ];

        $cupom->produtos()->sync($produtos);
        $cupom->emails()->delete();
        $cupom->emails()->createMany(array_map(fn ($email) => ['email' => $email], $emails));

        $depois = ['produtos' => collect($produtos)->sort()->values()->all(), 'emails' => collect($emails)->sort()->values()->all()];

        if ($antes !== $depois) {
            Auditoria::registrar('alterado', $cupom, antes: $antes, depois: $depois);
        }
    }

    private function opcoes(): array
    {
        return [
            'produtosDisponiveis' => Produto::query()->orderBy('tipo')->ordenados()->get(['id', 'nome', 'tipo', 'eh_kit', 'ativo']),
        ];
    }
}
