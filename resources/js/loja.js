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

    /** Retorna 'ok' ou 'conflito' (pronta entrega e encomenda não se misturam: RF-CHK-02). */
    adicionar(item) {
        if (this.tipo && this.tipo !== item.tipo) return 'conflito';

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
            return this.variacao?.preco ?? Math.min(...this.dados.variacoes.map((v) => v.preco));
        },

        get pecasCompletas() {
            return this.pecas.every((id) => id !== '');
        },

        get pronto() {
            if (this.dados.situacao === 'em_breve') return false;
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
            return null;
        },

        adicionar(substituir = false) {
            this.tentou = true;
            if (!this.pronto) return;

            const pecas = this.dados.kit ? this.pecas.map(Number) : [];
            const item = {
                chave: [this.dados.id, this.variacao?.id ?? 'kit', ...pecas].join('-'),
                produto_id: this.dados.id,
                variacao_id: this.variacao?.id ?? null,
                pecas,
                quantidade: this.quantidade,
                tipo: this.dados.tipo,
            };

            const loja = Alpine.store('carrinho');
            if (substituir) loja.esvaziar();
            if (loja.adicionar(item) === 'conflito') {
                this.conflito = true;
                return;
            }

            this.conflito = false;
            this.tentou = false;
            this.mensagem = 'Quack! Adicionado ao carrinho.';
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
                        itens: itens.map(({ produto_id, variacao_id, pecas, quantidade }) => ({ produto_id, variacao_id, pecas, quantidade })),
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

document.addEventListener('alpine:init', () => {
    window.Alpine.store('carrinho', carrinho);
    window.Alpine.data('produtoLoja', produtoLoja);
    window.Alpine.data('paginaCarrinho', paginaCarrinho);
});
