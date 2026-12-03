/*
 * Loja pública: carrinho guardado no aparelho (localStorage) e escolha de variações.
 * O navegador só guarda ids e quantidades; nome, preço e disponibilidade vêm sempre do servidor.
 */

const CHAVE = 'duckstore.carrinho.v1';
const CHAVE_CUPOM = 'duckstore.cupom.v1';
const MAX_QUANTIDADE = 10;

export const reais = (centavos) =>
    (centavos / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

function ler() {
    try {
        const dados = JSON.parse(localStorage.getItem(CHAVE) ?? '[]');
        return Array.isArray(dados) ? dados.filter((i) => i && i.chave && i.produto_id) : [];
    } catch {
        return [];
    }
}

const carrinho = {
    itens: [],
    cupom: '',

    init() {
        this.itens = ler();
        this.cupom = localStorage.getItem(CHAVE_CUPOM) ?? '';
        // Outra aba mudou o carrinho: acompanha.
        window.addEventListener('storage', (e) => {
            if (e.key === CHAVE) this.itens = ler();
            if (e.key === CHAVE_CUPOM) this.cupom = e.newValue ?? '';
        });
    },

    aplicarCupom(codigo) {
        this.cupom = (codigo ?? '').replace(/\s+/g, '').toUpperCase();
        try {
            this.cupom ? localStorage.setItem(CHAVE_CUPOM, this.cupom) : localStorage.removeItem(CHAVE_CUPOM);
        } catch {
            // sem armazenamento: vale enquanto a página estiver aberta
        }
    },

    get quantidade() {
        return this.itens.reduce((soma, i) => soma + i.quantidade, 0);
    },

    get tipo() {
        return this.itens[0]?.tipo ?? null;
    },

    salvar() {
        try {
            localStorage.setItem(CHAVE, JSON.stringify(this.itens));
        } catch {
            // Navegação privada sem armazenamento: o carrinho vale só enquanto a página estiver aberta.
        }
    },

    /**
     * Retorna 'ok', 'conflito' (pronta entrega e encomenda não se misturam: RF-CHK-02)
     * ou 'campanha' (uma campanha por carrinho: RF-CHK-03).
     */
    adicionar(item) {
        if (this.tipo && this.tipo !== item.tipo) return 'conflito';
        const campanha = this.itens[0]?.campanha_id ?? null;
        if (item.tipo === 'encomenda' && campanha && campanha !== item.campanha_id) return 'campanha';

        const existente = this.itens.find((i) => i.chave === item.chave);
        if (existente) {
            existente.quantidade = Math.min(MAX_QUANTIDADE, existente.quantidade + item.quantidade);
        } else {
            this.itens.push({ ...item, quantidade: Math.min(MAX_QUANTIDADE, item.quantidade) });
        }
        this.salvar();
        return 'ok';
    },

    alterar(chave, quantidade) {
        const item = this.itens.find((i) => i.chave === chave);
        if (!item) return;
        item.quantidade = Math.max(1, Math.min(MAX_QUANTIDADE, quantidade));
        this.salvar();
    },

    remover(chave) {
        this.itens = this.itens.filter((i) => i.chave !== chave);
        this.salvar();
    },

    esvaziar() {
        this.itens = [];
        this.salvar();
        this.aplicarCupom('');
    },
};

/** Página do produto: escolha de cor/tamanho/modelo (ou das peças do kit), galeria e "adicionar". */
function produtoLoja(dados) {
    const unica = dados.variacoes.length === 1 ? dados.variacoes[0] : null;

    return {
        dados,
        cor: dados.opcoes.cores[0]?.nome ?? '',
        tamanho: unica?.tamanho ?? (dados.opcoes.tamanhos.length === 1 ? dados.opcoes.tamanhos[0] : ''),
        modelo: unica?.modelo ?? (dados.opcoes.modelos.length === 1 ? dados.opcoes.modelos[0] : ''),
        pecas: dados.pecas.map((p) => (p.variacoes.length === 1 ? p.variacoes[0].id : '')),
        personalizacao: Object.fromEntries((dados.campos ?? []).map((c) => [c.id, ''])),
        foto: 0,
        quantidade: 1,
        medidas: false,
        tentou: false,
        mensagem: null,
        conflito: false,

        get fotos() {
            const daCor = this.dados.imagens.filter((i) => !i.cor || i.cor === this.cor);
            return daCor.length ? daCor : this.dados.imagens;
        },

        /** Variação que casa com as opções escolhidas (opção sem valores no produto é ignorada). */
        get variacao() {
            if (this.dados.kit) return null;
            return this.dados.variacoes.find((v) =>
                (!this.dados.opcoes.tamanhos.length || v.tamanho === this.tamanho) &&
                (!this.dados.opcoes.cores.length || v.cor === this.cor) &&
                (!this.dados.opcoes.modelos.length || v.modelo === this.modelo)
            ) ?? null;
        },

        /** Situação de um tamanho/modelo na cor (e modelo/tamanho) atual, para riscar o que esgotou. */
        situacaoDe(campo, valor) {
            const candidatas = this.dados.variacoes.filter((v) =>
                v[campo] === valor &&
                (campo === 'cor' || !this.dados.opcoes.cores.length || v.cor === this.cor) &&
                (campo !== 'tamanho' || !this.dados.opcoes.modelos.length || !this.modelo || v.modelo === this.modelo) &&
                (campo !== 'modelo' || !this.dados.opcoes.tamanhos.length || !this.tamanho || v.tamanho === this.tamanho)
            );
            if (!candidatas.length) return 'inexistente';
            return candidatas.some((v) => v.situacao !== 'esgotado') ? 'disponivel' : 'esgotado';
        },

        escolherCor(nome) {
            this.cor = nome;
            this.foto = 0;
        },

        get preco() {
            if (this.dados.kit) return this.dados.preco;
            const base = this.variacao?.preco ?? Math.min(...this.dados.variacoes.map((v) => v.preco));
            return base + (this.personalizado ? this.dados.acrescimo : 0);
        },

        /** Algum campo de personalização preenchido (o acréscimo vale uma vez por peça). */
        get personalizado() {
            return Object.values(this.personalizacao).some((v) => String(v ?? '').trim() !== '');
        },

        /** Mesmas regras do servidor (Carrinho::personalizacao). */
        erroDoCampo(campo) {
            const valor = String(this.personalizacao[campo.id] ?? '').trim();
            if (valor === '') return campo.obrigatorio ? 'Preencha este campo.' : null;
            if (campo.tipo === 'numero') {
                if (!/^-?\d+$/.test(valor)) return 'Use só números inteiros.';
                const n = Number(valor);
                if (campo.minimo !== null && n < campo.minimo) return `O mínimo é ${campo.minimo}.`;
                if (campo.maximo !== null && n > campo.maximo) return `O máximo é ${campo.maximo}.`;
            } else if (campo.max_caracteres && valor.length > campo.max_caracteres) {
                return `Até ${campo.max_caracteres} caracteres.`;
            }
            return null;
        },

        get pecasCompletas() {
            return this.pecas.every((id) => id !== '');
        },

        get pronto() {
            if (['em_breve', 'encerrada'].includes(this.dados.situacao)) return false;
            if ((this.dados.campos ?? []).some((c) => this.erroDoCampo(c))) return false;
            if (this.dados.kit) {
                return this.pecasCompletas && this.pecas.every((id, i) =>
                    this.dados.pecas[i].variacoes.find((v) => v.id === Number(id))?.situacao !== 'esgotado');
            }
            return this.variacao !== null && this.variacao.situacao !== 'esgotado';
        },

        get falta() {
            if (this.dados.kit) return this.pecasCompletas ? null : 'Escolha a opção de cada peça.';
            const nomes = [];
            if (this.dados.opcoes.cores.length && !this.cor) nomes.push('a cor');
            if (this.dados.opcoes.tamanhos.length && !this.tamanho) nomes.push('o tamanho');
            if (this.dados.opcoes.modelos.length && !this.modelo) nomes.push('o modelo');
            if (nomes.length) return 'Escolha ' + nomes.join(' e ') + '.';
            if (!this.variacao) return 'Essa combinação não existe. Escolha outra.';
            if (this.variacao.situacao === 'esgotado') return 'Essa opção esgotou.';
            if ((this.dados.campos ?? []).some((c) => this.erroDoCampo(c))) return 'Confira a personalização.';
            return null;
        },

        adicionar(substituir = false) {
            this.tentou = true;
            if (!this.pronto) return;

            const pecas = this.dados.kit ? this.pecas.map(Number) : [];
            // Só os campos preenchidos; a mesma peça com personalização diferente é outra linha.
            const personalizacao = Object.fromEntries(Object.entries(this.personalizacao)
                .map(([id, v]) => [id, String(v ?? '').trim()]).filter(([, v]) => v !== ''));
            const item = {
                chave: [this.dados.id, this.variacao?.id ?? 'kit', ...pecas].join('-') +
                    (Object.keys(personalizacao).length ? '-' + JSON.stringify(personalizacao) : ''),
                produto_id: this.dados.id,
                variacao_id: this.variacao?.id ?? null,
                pecas,
                personalizacao,
                quantidade: this.quantidade,
                tipo: this.dados.tipo,
                campanha_id: this.dados.campanha_id,
            };

            const loja = Alpine.store('carrinho');
            if (substituir) loja.esvaziar();
            const resultado = loja.adicionar(item);
            if (resultado !== 'ok') {
                this.conflito = resultado;
                return;
            }

            this.conflito = false;
            this.tentou = false;
            this.mensagem = this.dados.tipo === 'encomenda' ? 'Quack! Adicionado à reserva.' : 'Quack! Adicionado ao carrinho.';
            clearTimeout(this._timer);
            this._timer = setTimeout(() => (this.mensagem = null), 4000);
        },

        reais,
    };
}

/** Página do carrinho: confere tudo no servidor sempre que o carrinho muda. */
function paginaCarrinho(urlConferir) {
    return {
        carregando: true,
        falhou: false,
        resposta: { itens: [], subtotal: 0, desconto: 0, total: 0, cupom: null, parcelamento: null, pode_finalizar: false, aviso: null },
        codigo: '',

        init() {
            this.conferir();
            this.$watch('$store.carrinho.itens', () => this.conferir());
            this.$watch('$store.carrinho.cupom', () => this.conferir());
        },

        aplicar() {
            if (this.codigo.trim()) Alpine.store('carrinho').aplicarCupom(this.codigo);
            this.codigo = '';
        },

        async conferir() {
            const itens = Alpine.store('carrinho').itens;
            const pedido = (this._pedido = (this._pedido ?? 0) + 1);
            if (!itens.length) {
                this.resposta = { itens: [], subtotal: 0, desconto: 0, total: 0, cupom: null, parcelamento: null, pode_finalizar: false, aviso: null };
                this.carregando = false;
                return;
            }
            this.falhou = false;
            try {
                const r = await fetch(urlConferir, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    },
                    body: JSON.stringify({
                        itens: itens.map(({ produto_id, variacao_id, pecas, personalizacao, quantidade }) => ({ produto_id, variacao_id, pecas, personalizacao, quantidade })),
                        cupom: Alpine.store('carrinho').cupom || null,
                    }),
                });
                if (!r.ok) throw new Error(r.status);
                const resposta = await r.json();
                if (pedido === this._pedido) this.resposta = resposta; // ignora respostas atrasadas
            } catch {
                this.falhou = true;
            } finally {
                this.carregando = false;
            }
        },

        /** Linhas da resposta junto com a chave do item guardado (mesma ordem). */
        get linhas() {
            const itens = Alpine.store('carrinho').itens;
            return this.resposta.itens
                .map((linha, i) => ({ ...linha, chave: itens[i]?.chave, quantidade: itens[i]?.quantidade ?? linha.quantidade }))
                .filter((l) => l.chave);
        },

        reais,
    };
}

/** Contagem regressiva (dias, horas, minutos, segundos) até uma data ISO. */
function contagem(alvo) {
    return {
        partes: [],
        init() {
            this.atualizar();
            this._timer = setInterval(() => this.atualizar(), 1000);
        },
        destroy() {
            clearInterval(this._timer);
        },
        atualizar() {
            let s = Math.max(0, Math.floor((new Date(alvo) - Date.now()) / 1000));
            const dias = Math.floor(s / 86400);
            s %= 86400;
            const dois = (n) => String(n).padStart(2, '0');
            this.partes = [
                { rotulo: 'dias', valor: dias },
                { rotulo: 'horas', valor: dois(Math.floor(s / 3600)) },
                { rotulo: 'min', valor: dois(Math.floor((s % 3600) / 60)) },
                { rotulo: 'seg', valor: dois(s % 60) },
            ];
        },
    };
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('contagem', contagem);
    window.Alpine.store('carrinho', carrinho);
    window.Alpine.data('produtoLoja', produtoLoja);
    window.Alpine.data('paginaCarrinho', paginaCarrinho);
});
