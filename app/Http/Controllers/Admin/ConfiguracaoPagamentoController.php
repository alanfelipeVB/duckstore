<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modulos\Conteudo\Configuracoes;
use App\Modulos\Pagamentos\ConfiguracaoPagamento;
use App\Modulos\Pagamentos\WebhookMercadoPago;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Configurações de pagamento (RF-CFG-01..05). Tokens de acesso ficam criptografados e nunca voltam
 * para a tela: o campo vazio mantém o valor atual.
 */
class ConfiguracaoPagamentoController extends Controller
{
    private const SEGREDOS = ['mp_teste_access_token', 'mp_producao_access_token', 'mp_webhook_segredo'];

    public function __construct(
        private readonly Configuracoes $configuracoes,
        private readonly ConfiguracaoPagamento $pagamento,
    ) {}

    public function edit(WebhookMercadoPago $webhook): View
    {
        return view('admin.pagamentos.edit', [
            'pagamento' => $this->pagamento,
            'configuracoes' => $this->configuracoes,
            'ambientes' => $this->ambientesPermitidos(),
            'ultimoEvento' => $webhook->ultimoEvento(),
            'ultimaRecusa' => $webhook->ultimaRecusa(),
            'tokens' => [
                'mp_teste_access_token' => $this->configuracoes->temSegredo('mp_teste_access_token'),
                'mp_producao_access_token' => $this->configuracoes->temSegredo('mp_producao_access_token'),
                'mp_webhook_segredo' => $this->configuracoes->temSegredo('mp_webhook_segredo'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'pagamento_ambiente' => ['required', Rule::in(array_keys($this->ambientesPermitidos()))],
            'mp_teste_public_key' => ['nullable', 'string', 'max:100', 'regex:/^TEST-[\w-]+$/'],
            'mp_producao_public_key' => ['nullable', 'string', 'max:100', 'regex:/^APP_USR-[\w-]+$/'],
            'mp_teste_access_token' => ['nullable', 'string', 'max:200', 'regex:/^TEST-[\w-]+$/'],
            'mp_producao_access_token' => ['nullable', 'string', 'max:200', 'regex:/^APP_USR-[\w-]+$/'],
            'mp_webhook_segredo' => ['nullable', 'string', 'max:200'],
            'remover' => ['array'],
            'remover.*' => [Rule::in(self::SEGREDOS)],
            'troca_prazo_dias' => ['required', 'integer', 'min:0', 'max:90'],
        ], [
            'mp_teste_public_key.regex' => 'A Public Key de teste começa com TEST-.',
            'mp_teste_access_token.regex' => 'O Access Token de teste começa com TEST-.',
            'mp_producao_public_key.regex' => 'A Public Key de produção começa com APP_USR-.',
            'mp_producao_access_token.regex' => 'O Access Token de produção começa com APP_USR-.',
        ], [
            'troca_prazo_dias' => 'prazo de troca',
        ]);

        $pix = $request->boolean('pagamento_pix_ativo');
        $cartao = $request->boolean('pagamento_cartao_ativo');
        if (! $pix && ! $cartao) {
            throw ValidationException::withMessages(['pagamento_pix_ativo' => 'Deixe ao menos uma forma de pagamento ativa.']);
        }

        DB::transaction(function () use ($dados, $pix, $cartao) {
            $this->configuracoes->salvar([
                'pagamento_ambiente' => $dados['pagamento_ambiente'],
                'pagamento_pix_ativo' => $pix,
                'pagamento_cartao_ativo' => $cartao,
                'mp_teste_public_key' => $dados['mp_teste_public_key'] ?? $this->configuracoes->get('mp_teste_public_key'),
                'mp_producao_public_key' => $dados['mp_producao_public_key'] ?? $this->configuracoes->get('mp_producao_public_key'),
                'troca_prazo_dias' => (int) $dados['troca_prazo_dias'],
            ]);

            foreach (self::SEGREDOS as $chave) {
                if (in_array($chave, $dados['remover'] ?? [], true)) {
                    $this->configuracoes->salvarSegredo($chave, null);
                } elseif (filled($dados[$chave] ?? null)) {
                    $this->configuracoes->salvarSegredo($chave, $dados[$chave]);
                }
            }
        });

        $aviso = $this->pagamento->disponivel() ? null : ' Atenção: com essas opções, a loja ainda não consegue receber pagamentos.';

        return back()->with('sucesso', 'Configurações de pagamento salvas.'.$aviso);
    }

    /** O simulador só aparece fora do servidor de produção. */
    private function ambientesPermitidos(): array
    {
        return $this->pagamento->simuladorPermitido()
            ? ConfiguracaoPagamento::AMBIENTES
            : array_diff_key(ConfiguracaoPagamento::AMBIENTES, ['simulador' => true]);
    }
}
