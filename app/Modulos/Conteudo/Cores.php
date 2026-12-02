<?php

namespace App\Modulos\Conteudo;

/**
 * Cores da loja: gera os tons a partir da cor principal, escolhe a cor de texto
 * sobre a cor de apoio e avisa quando o contraste prejudica a leitura (WCAG).
 */
class Cores
{
    public const PRINCIPAL_PADRAO = '#741f35';

    public const APOIO_PADRAO = '#e0b354';

    /** Mistura com branco (positivo) ou preto (negativo) para cada tom; 700 é a cor escolhida. */
    private const TONS = [
        50 => 0.95, 100 => 0.89, 200 => 0.77, 300 => 0.58, 400 => 0.38, 500 => 0.2, 600 => 0.09,
        700 => 0.0, 800 => -0.18, 900 => -0.33, 950 => -0.62,
    ];

    /** @return array<int, string> tom => #rrggbb */
    public function escala(string $hex): array
    {
        $base = $this->rgb($hex);
        $escala = [];

        foreach (self::TONS as $tom => $mistura) {
            $alvo = $mistura >= 0 ? 255 : 0;
            $peso = abs($mistura);
            $escala[$tom] = $this->hex(array_map(fn (int $canal) => (int) round($canal + ($alvo - $canal) * $peso), $base));
        }

        return $escala;
    }

    /** Texto (quase preto ou branco) com melhor leitura sobre a cor informada. */
    public function textoSobre(string $hex): string
    {
        return $this->contraste($hex, '#ffffff') >= $this->contraste($hex, '#1c1917') ? '#ffffff' : '#1c1917';
    }

    /** Razão de contraste WCAG entre duas cores (1 a 21). */
    public function contraste(string $a, string $b): float
    {
        $la = $this->luminancia($a);
        $lb = $this->luminancia($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /**
     * Avisos de leitura difícil (não impedem salvar).
     *
     * @return list<string>
     */
    public function alertas(string $principal, string $apoio): array
    {
        $alertas = [];

        if ($this->contraste($principal, '#ffffff') < 4.5) {
            $alertas[] = 'A cor principal está clara demais: textos brancos sobre ela (cabeçalho, botões) ficam difíceis de ler.';
        }

        if ($this->contraste($apoio, $this->textoSobre($apoio)) < 4.5) {
            $alertas[] = 'A cor de apoio tem pouco contraste com qualquer texto: selos e botões dourados ficam difíceis de ler.';
        }

        if ($this->contraste($apoio, $principal) < 3) {
            $alertas[] = 'A cor de apoio é parecida demais com a principal: o destaque do logo e os selos sobre fundo principal somem.';
        }

        return $alertas;
    }

    /** Variáveis CSS que sobrescrevem as cores da loja (o painel não é afetado). */
    public function css(string $principal, string $apoio): string
    {
        $linhas = [];

        foreach ($this->escala($principal) as $tom => $cor) {
            $linhas[] = "--color-vinho-{$tom}: {$cor};";
        }

        $linhas[] = "--apoio: {$apoio};";
        $linhas[] = '--apoio-texto: '.$this->textoSobre($apoio).';';

        return '.loja{'.implode('', $linhas).'}';
    }

    public static function valida(?string $hex): bool
    {
        return is_string($hex) && preg_match('/^#[0-9a-fA-F]{6}$/', $hex) === 1;
    }

    /** @return array{int, int, int} */
    private function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** @param  array<int, int>  $rgb */
    private function hex(array $rgb): string
    {
        return sprintf('#%02x%02x%02x', ...$rgb);
    }

    private function luminancia(string $hex): float
    {
        [$r, $g, $b] = array_map(function (int $canal) {
            $c = $canal / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, $this->rgb($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
