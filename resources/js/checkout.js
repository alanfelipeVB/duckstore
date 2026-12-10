/*
 * Checkout e página de pagamento da loja.
 * O navegador lembra os dados do cliente só neste aparelho (RF-CHK-05); valores e estoque vêm do servidor.
 */
import { reais } from './loja.js';

const CHAVE_CLIENTE = 'duckstore.cliente.v1';

const token = () => document.querySelector('meta[name=csrf-token]').content;

async function enviarJson(url, corpo, metodo = 'POST') {
    const r = await fetch(url, {
        method: metodo,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token() },
        body: corpo === undefined ? undefined : JSON.stringify(corpo),
    });
    const dados = await r.json().catch(() => ({}));
    return { ok: r.ok, status: r.status, dados };
}

/**
 * Token do anti-robô (Turnstile) da página, se ele estiver ligado. A verificação invisível roda ao abrir
 * a página; se alguém clicar muito rápido, espera até 8 s pelo token antes de enviar.
 */
async function tokenAntiRobo() {
    const campo = () => document.querySelector('[name="cf-turnstile-response"]');
    if (!document.querySelector('.cf-turnstile')) return null;
    for (let i = 0; i < 40 && !campo()?.value; i++) {
        await new Promise((r) => setTimeout(r, 200));
    }
    return campo()?.value || null;
}

function lerCliente() {
    try {
        return JSON.parse(localStorage.getItem(CHAVE_CLIENTE) ?? 'null');
    } catch {
        return null;
    }
}

/** Checkout de página única. */
export function paginaCheckout(urls) {
    const salvo = lerCliente();

    return {
        carregando: true,
        enviando: false,
        mensagem: null,
        erros: {},
        lembrar: true,
        resumo: { itens: [], subtotal: 0, desconto: 0, total: 0, cupom: null, pode_finalizar: false },
        dados: {
            nome: salvo?.nome ?? '',
            email: salvo?.email ?? '',
            whatsapp: salvo?.whatsapp ?? '',
            curso: salvo?.curso ?? '',
            periodo: salvo?.periodo ?? '',
            aceite_termos: false,
            aceite_sem_reembolso: false,
            whatsapp_autorizado: salvo?.whatsapp_autorizado ?? false,
        },
        campos: [
            { nome: 'nome', rotulo: 'Nome completo', tipo: 'text', auto: 'name', max: 120 },
            { nome: 'email', rotulo: 'E-mail', tipo: 'email', auto: 'email', modo: 'email', max: 254, exemplo: 'voce@exemplo.com' },
            { nome: 'whatsapp', rotulo: 'WhatsApp com DDD', tipo: 'tel', auto: 'tel', modo: 'tel', max: 20, exemplo: '(38) 99999-9999' },
            { nome: 'curso', rotulo: 'Curso', tipo: 'text', max: 80, exemplo: 'Odontologia' },
            { nome: 'periodo', rotulo: 'Período', tipo: 'text', max: 40, exemplo: '3º período' },
        ],

        async init() {
            const carrinho = Alpine.store('carrinho');
            if (!carrinho.itens.length) {
                this.carregando = false;
                return;
            }
            const { ok, dados } = await enviarJson(urls.conferir, { itens: this.itensDoCarrinho(), cupom: carrinho.cupom || null });
            if (ok) this.resumo = dados;
            this.carregando = false;
        },

        /** Carrinho de encomenda termina em "Confirmar reserva", sem pagamento (RF-CHK-08). */
        get encomenda() {
            return this.resumo.tipo === 'encomenda';
        },

        itensDoCarrinho() {
            return Alpine.store('carrinho').itens.map(({ produto_id, variacao_id, pecas, personalizacao, quantidade }) => ({ produto_id, variacao_id, pecas, personalizacao, quantidade }));
        },

        async enviar() {
            this.erros = {};
            this.mensagem = null;
            this.enviando = true;
            const { ok, status, dados } = await enviarJson(urls.finalizar, {
                ...this.dados,
                'cf-turnstile-response': await tokenAntiRobo(),
                itens: this.itensDoCarrinho(),
                cupom: Alpine.store('carrinho').cupom || null,
            }).catch(() => ({ ok: false, status: 0, dados: {} }));

            if (ok) {
                this.guardarCliente();
                Alpine.store('carrinho').esvaziar();
                window.location.href = dados.url;
                return;
            }

            this.enviando = false;
            window.turnstile?.reset(); // o token vale uma vez só
            if (status === 422) {
                this.erros = Object.fromEntries(Object.entries(dados.errors ?? {}).map(([campo, msgs]) => [campo, msgs[0]]));
                this.mensagem = this.erros.turnstile ?? 'Confira os campos marcados.';
            } else if (status === 409) {
                this.resumo = dados.carrinho ?? this.resumo;
                this.mensagem = dados.mensagem + ' Volte ao carrinho para ajustar.';
            } else if (status === 429) {
                this.mensagem = 'Muitas tentativas seguidas. Espere um minuto e tente de novo.';
            } else {
                this.mensagem = dados.mensagem ?? 'Não conseguimos finalizar agora. Verifique sua internet e tente de novo.';
            }
        },

        guardarCliente() {
            try {
                if (this.lembrar) {
                    const { nome, email, whatsapp, curso, periodo, whatsapp_autorizado } = this.dados;
                    localStorage.setItem(CHAVE_CLIENTE, JSON.stringify({ nome, email, whatsapp, curso, periodo, whatsapp_autorizado }));
                } else {
                    localStorage.removeItem(CHAVE_CLIENTE);
                }
            } catch {
                // sem armazenamento: segue sem lembrar
            }
        },

        reais,
    };
}

/** Página de pagamento: PIX com confirmação automática e cartão com parcelas da loja. */
export function paginaPagamento(config) {
    return {
        ...config,
        aba: config.pixAtivo ? 'pix' : 'cartao',
        pix: config.situacao.pix,
        enviando: false,
        mensagem: null,
        copiado: false,
        restante: '',
        parcelas: 1,
        resultado: 'aprovado',
        titular: '',
        cpf: '',
        _mp: null,
        _analise: false,
        _cartao: { metodo: null, emissor: null },

        init() {
            if (this.situacao.status !== 'aberta') return;
            this.contar();
            setInterval(() => this.contar(), 1000);
            setInterval(() => this.verificar(), 5000);
            if (this.aba === 'cartao') this.$nextTick(() => this.montarCartao());
        },

        get opcaoEscolhida() {
            return this.opcoes.find((o) => o.parcelas === this.parcelas);
        },

        rotuloParcela(o) {
            return o.parcelas === 1
                ? `À vista: ${reais(o.total)}`
                : `${o.parcelas}x de ${reais(o.valor_parcela)}` + (o.juros ? ` (total ${reais(o.total)})` : ' sem juros');
        },

        contar() {
            const ms = new Date(this.situacao.expira_em) - new Date();
            if (ms <= 0) {
                this.restante = '0:00';
                this.verificar(true);
                return;
            }
            const s = Math.floor(ms / 1000);
            // Encomenda: o prazo (Data Y) pode estar a dias daqui.
            const dias = Math.floor(s / 86400);
            const horas = Math.floor((s % 86400) / 3600);
            if (dias > 0) {
                this.restante = `${dias} dia${dias > 1 ? 's' : ''}` + (horas ? ` e ${horas} h` : '');
            } else if (horas > 0) {
                this.restante = `${horas} h ${String(Math.floor((s % 3600) / 60)).padStart(2, '0')} min`;
            } else {
                this.restante = `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')} min`;
            }
        },

        /** Pago ou encerrado: recarrega para mostrar a confirmação (ou o aviso de prazo). */
        aplicar(situacao) {
            if (situacao.status !== 'aberta') {
                window.location.reload();
                return;
            }
            this.situacao = situacao;
            this.pix = situacao.pix;
        },

        async verificar(forcar = false) {
            if (!this.pix && !this._analise && !forcar) return;
            if (this._verificando) return;
            this._verificando = true;
            try {
                const r = await fetch(this.urls.situacao, { headers: { Accept: 'application/json' } });
                if (r.ok) this.aplicar(await r.json());
            } finally {
                this._verificando = false;
            }
        },

        async gerarPix() {
            this.mensagem = null;
            this.enviando = true;
            const { ok, dados } = await enviarJson(this.urls.pix, {}).catch(() => ({ ok: false, dados: {} }));
            this.enviando = false;
            ok ? this.aplicar(dados) : (this.mensagem = dados.mensagem ?? 'Não conseguimos gerar o PIX. Tente de novo.');
        },

        async copiar() {
            await navigator.clipboard?.writeText(this.pix.copia_cola);
            this.copiado = true;
            setTimeout(() => (this.copiado = false), 2000);
        },

        async simular(resultado) {
            const { ok, dados } = await enviarJson(this.urls.simular, { resultado });
            if (ok) this.aplicar(dados);
        },

        /** Campos seguros do Mercado Pago (só fora do simulador). */
        montarCartao() {
            if (this.simulador || this._mp || !window.MercadoPago || !this.publicKey) return;
            const mp = (this._mp = new window.MercadoPago(this.publicKey, { locale: 'pt-BR' }));
            const numero = mp.fields.create('cardNumber', { placeholder: '0000 0000 0000 0000' }).mount('mp-numero');
            mp.fields.create('expirationDate', { placeholder: 'MM/AA' }).mount('mp-validade');
            mp.fields.create('securityCode', { placeholder: '123' }).mount('mp-cvv');

            numero.on('binChange', async ({ bin }) => {
                if (!bin) return;
                const { results } = await mp.getPaymentMethods({ bin });
                const metodo = results?.[0];
                if (!metodo) return;
                this._cartao.metodo = metodo.id;
                if (metodo.additional_info_needed?.includes('issuer_id')) {
                    const emissores = await mp.getIssuers({ paymentMethodId: metodo.id, bin });
                    this._cartao.emissor = emissores?.[0]?.id ?? null;
                } else {
                    this._cartao.emissor = metodo.issuer?.id ?? null;
                }
            });
        },

        async pagarCartao() {
            this.mensagem = null;
            this.enviando = true;
            const corpo = { parcelas: this.parcelas };

            try {
                if (this.simulador) {
                    corpo.resultado = this.resultado;
                } else {
                    const documento = this.cpf.replace(/\D/g, '');
                    if (!this._mp) throw new Error('O formulário do cartão não carregou. Recarregue a página.');
                    if (!this.titular.trim() || documento.length !== 11) throw new Error('Informe o nome impresso no cartão e o CPF do titular.');
                    const cartao = await this._mp.fields.createCardToken({
                        cardholderName: this.titular.trim(),
                        identificationType: 'CPF',
                        identificationNumber: documento,
                    });
                    Object.assign(corpo, { token: cartao.id, metodo: this._cartao.metodo, emissor: this._cartao.emissor, documento });
                }
            } catch (e) {
                this.enviando = false;
                this.mensagem = e?.message?.startsWith('O formulário') || e?.message?.startsWith('Informe')
                    ? e.message
                    : 'Confira os dados do cartão.';
                return;
            }

            const { ok, dados } = await enviarJson(this.urls.cartao, corpo).catch(() => ({ ok: false, dados: {} }));
            this.enviando = false;

            if (!ok) {
                this.mensagem = dados.message ?? dados.mensagem ?? 'Não conseguimos enviar o pagamento. Tente de novo.';
                return;
            }
            if (dados.cartao?.status === 'recusado') {
                this.mensagem = (dados.cartao.motivo ?? 'Pagamento recusado.') + ' Você pode tentar de novo ou pagar com PIX.';
                return;
            }
            if (dados.cartao?.status === 'pendente') {
                this._analise = true; // cartão em análise: a página segue perguntando
                this.mensagem = 'Pagamento em análise pelo banco. Esta página atualiza sozinha quando houver resposta.';
            }
            this.aplicar(dados);
        },

        reais,
    };
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('paginaCheckout', paginaCheckout);
    window.Alpine.data('paginaPagamento', paginaPagamento);
});
