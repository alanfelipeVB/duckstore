<?php

namespace App\Modulos\Pagamentos;

/**
 * Confere o cabeçalho x-signature dos webhooks do Mercado Pago (RNF-08).
 *
 * O MP assina o texto "id:{data.id};request-id:{x-request-id};ts:{ts};" com HMAC-SHA256 usando a
 * "assinatura secreta" da aplicação. Partes ausentes são omitidas do texto.
 */
final class AssinaturaMercadoPago
{
    public static function valida(string $segredo, ?string $cabecalho, ?string $requestId, ?string $dataId): bool
    {
        $partes = [];
        foreach (explode(',', (string) $cabecalho) as $parte) {
            [$chave, $valor] = array_pad(explode('=', trim($parte), 2), 2, null);
            if ($chave !== null && $valor !== null) {
                $partes[trim($chave)] = trim($valor);
            }
        }

        if (empty($partes['ts']) || empty($partes['v1'])) {
            return false;
        }

        return hash_equals(self::assinar($segredo, $partes['ts'], $requestId, $dataId), strtolower($partes['v1']));
    }

    public static function assinar(string $segredo, string $ts, ?string $requestId, ?string $dataId): string
    {
        $texto = '';
        if (filled($dataId)) {
            // IDs alfanuméricos são assinados em minúsculas.
            $texto .= 'id:'.(ctype_alnum($dataId) ? strtolower($dataId) : $dataId).';';
        }
        if (filled($requestId)) {
            $texto .= "request-id:{$requestId};";
        }
        $texto .= "ts:{$ts};";

        return hash_hmac('sha256', $texto, $segredo);
    }
}
