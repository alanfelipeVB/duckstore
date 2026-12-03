/*
 * Painel: simulador de parcelamento. Repete a conta do servidor (App\Modulos\Precificacao\Juros)
 * só com inteiros: juros em centavos arredondados meio para cima, parcela arredondada para cima.
 */
import { reais } from './loja.js';

const MAXIMO_ABSOLUTO = 12;

/** "1.234,56" → 123456; inválido → null. */
export function centavos(texto) {
    const limpo = String(texto ?? '').replace(/R\$|\s/g, '');
    if (!/^\d{1,3}(\.?\d{3})*(,\d{1,2})?$/.test(limpo)) return null;
    const [inteiro, fracao = ''] = limpo.replace(/\./g, '').split(',');
    return Number(inteiro) * 100 + Number(fracao.padEnd(2, '0'));
}

/** "4,5" → 450; vazio ou inválido → null. */
export function centesimos(texto) {
    const limpo = String(texto ?? '').replace(/%|\s/g, '');
    if (!/^\d{1,3}(,\d{1,2})?$/.test(limpo)) return null;
    const [inteiro, fracao = ''] = limpo.split(',');
    return Number(inteiro) * 100 + Number(fracao.padEnd(2, '0'));
}

export function simuladorParcelas({ maximo, minima, percentuais }) {
    return {
        maximo,
        minima,
        percentuais,
        valor: '200,00',

        opcoes() {
            const total = centavos(this.valor);
            if (!total) return [];
            const minimaCentavos = centavos(this.minima) ?? 0;
            const lista = [{ parcelas: 1, juros: 0, total, valor_parcela: total }];

            for (let n = 2; n <= Math.min(this.maximo, MAXIMO_ABSOLUTO); n++) {
                const percentual = centesimos(this.percentuais[n]);
                if (percentual === null) continue;
                const juros = Math.floor((total * percentual + 5000) / 10000);
                const comJuros = total + juros;
                const parcela = Math.ceil(comJuros / n);
                if (parcela < minimaCentavos) continue;
                lista.push({ parcelas: n, juros, total: comJuros, valor_parcela: parcela });
            }

            return lista;
        },

        reais,
    };
}

/*
 * Venda manual (RF-MAN-01/02): monta os itens no formato do carrinho da loja. O total aqui é só uma
 * prévia (sem cupom); preço, estoque, cupom e personalização são conferidos no servidor ao salvar.
 */
export function vendaManual({ produtos, campanhas, inicial }) {
    const linhaNova = (p) => ({
        produto_id: p.id,
        variacao_id: p.variacoes.length === 1 ? p.variacoes[0].id : '',
        pecas: p.pecas.map((peca) => (peca.variacoes.length === 1 ? peca.variacoes[0].id : '')),
        quantidade: 1,
        personalizacao: {},
    });

    return {
        produtos,
        campanhas,
        tipo: inicial.tipo ?? 'estoque',
        campanhaId: inicial.campanha_id ?? campanhas[0]?.id ?? null,
        linhas: Array.isArray(inicial.linhas) ? inicial.linhas : [],
        escolhido: '',
        jaPago: Boolean(inicial.ja_pago),
        descontoTexto: inicial.desconto ?? '',

        get disponiveis() {
            return this.produtos.filter((p) => p.tipo === this.tipo && (this.tipo === 'estoque' || p.campanha_id == this.campanhaId));
        },
        get campanha() {
            return this.campanhas.find((c) => c.id == this.campanhaId) ?? null;
        },
        produto(id) {
            return this.produtos.find((p) => p.id == id) ?? null;
        },
        adicionar() {
            const p = this.produto(this.escolhido);
            if (p) this.linhas.push(linhaNova(p));
            this.escolhido = '';
        },
        remover(i) {
            this.linhas.splice(i, 1);
        },
        recomecar() {
            this.linhas = [];
            this.jaPago = false;
        },
        unitario(linha) {
            const p = this.produto(linha.produto_id);
            if (!p) return 0;
            let preco = p.eh_kit ? p.preco : (p.variacoes.find((v) => v.id == linha.variacao_id)?.preco ?? p.preco);
            if (p.acrescimo && Object.values(linha.personalizacao).some((v) => String(v ?? '').trim() !== '')) preco += p.acrescimo;
            return preco;
        },
        get subtotal() {
            return this.linhas.reduce((soma, l) => soma + this.unitario(l) * (parseInt(l.quantidade, 10) || 0), 0);
        },
        get desconto() {
            return centavos(this.descontoTexto) ?? 0;
        },
        get total() {
            return Math.max(0, this.subtotal - this.desconto);
        },
        get json() {
            return JSON.stringify(this.linhas.map((l) => ({ ...l, quantidade: parseInt(l.quantidade, 10) || 1 })));
        },

        reais,
    };
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('simuladorParcelas', simuladorParcelas);
    window.Alpine.data('vendaManual', vendaManual);
});
