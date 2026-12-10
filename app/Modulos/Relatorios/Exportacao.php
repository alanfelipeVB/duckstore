<?php

namespace App\Modulos\Relatorios;

use App\Support\Dinheiro;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Exporta tabelas de relatório (RF-REL-03): Excel com uma aba por tabela (dinheiro como número em reais)
 * ou CSV para Excel em português (separador ";", vírgula decimal, UTF-8 com BOM).
 */
class Exportacao
{
    /** @param list<Tabela> $tabelas */
    public function xlsx(array $tabelas, string $cabecalho): string
    {
        $caminho = tempnam(sys_get_temp_dir(), 'relatorio').'.xlsx';
        $negrito = (new Style)->withFontBold(true);
        $reais = (new Style)->withFormat('#,##0.00');
        $planilha = new Writer;
        $planilha->openToFile($caminho);

        foreach ($tabelas as $i => $tabela) {
            $aba = $i === 0 ? $planilha->getCurrentSheet() : $planilha->addNewSheetAndMakeItCurrent();
            $aba->setName(mb_substr(str_replace(['/', '\\', '?', '*', '[', ']', ':'], '-', $tabela->titulo), 0, 31));

            $planilha->addRow(Row::fromValuesWithStyle([$tabela->titulo.' · '.$cabecalho], $negrito));
            $planilha->addRow(Row::fromValuesWithStyle(array_keys($tabela->colunas), $negrito));
            foreach ($tabela->linhas as $linha) {
                $planilha->addRow($this->linhaXlsx($tabela, $linha, $reais));
            }
            if ($tabela->total !== null) {
                $planilha->addRow($this->linhaXlsx($tabela, $tabela->total, $reais->withFontBold(true)));
            }
            if ($tabela->nota !== null) {
                $planilha->addRow(Row::fromValues([]));
                $planilha->addRow(Row::fromValues([$tabela->nota]));
            }
        }

        $planilha->close();

        return $caminho;
    }

    /** @param list<Tabela> $tabelas */
    public function csv(array $tabelas, string $cabecalho): string
    {
        $arquivo = fopen('php://temp', 'r+');
        fwrite($arquivo, "\xEF\xBB\xBF");

        foreach ($tabelas as $i => $tabela) {
            if ($i > 0) {
                fputcsv($arquivo, [], ';');
            }
            fputcsv($arquivo, [$tabela->titulo.' · '.$cabecalho], ';');
            fputcsv($arquivo, array_keys($tabela->colunas), ';');
            foreach ([...$tabela->linhas, ...($tabela->total !== null ? [$tabela->total] : [])] as $linha) {
                fputcsv($arquivo, $this->valores($tabela, $linha, fn (int $c) => Dinheiro::paraCampo($c)), ';');
            }
        }

        rewind($arquivo);
        $conteudo = stream_get_contents($arquivo);
        fclose($arquivo);

        return $conteudo;
    }

    private function linhaXlsx(Tabela $tabela, array $linha, Style $reais): Row
    {
        $celulas = [];
        foreach ($this->valores($tabela, $linha, fn (int $c) => round($c / 100, 2)) as $i => $valor) {
            $celulas[] = $tabela->tipos()[$i] === Tabela::DINHEIRO && $valor !== ''
                ? Cell::fromValue($valor, $reais)
                : Cell::fromValue($valor);
        }

        return new Row($celulas);
    }

    /** Formata o dinheiro (centavos) com $dinheiro; vazio continua vazio. */
    private function valores(Tabela $tabela, array $linha, callable $dinheiro): array
    {
        $tipos = $tabela->tipos();

        return array_map(fn ($valor, $i) => match (true) {
            $valor === null || $valor === '' => '',
            $tipos[$i] === Tabela::DINHEIRO && is_int($valor) => $dinheiro($valor),
            default => $valor,
        }, array_values($linha), array_keys(array_values($linha)));
    }
}
