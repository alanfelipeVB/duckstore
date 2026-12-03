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

document.addEventListener('alpine:init', () => {
    window.Alpine.data('simuladorParcelas', simuladorParcelas);
});
