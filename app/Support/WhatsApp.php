<?php

namespace App\Support;

/** Link "wa.me" que abre o WhatsApp de quem clica com a mensagem pronta (RF-CMP-05). */
class WhatsApp
{
    /** Número brasileiro com DDD (10 ou 11 dígitos) vira 55 + número; com 55 na frente, fica como está. */
    public static function link(?string $numero, string $mensagem): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $numero);
        if (strlen($digitos) === 10 || strlen($digitos) === 11) {
            $digitos = '55'.$digitos;
        }
        if (strlen($digitos) < 12 || strlen($digitos) > 13) {
            return null;
        }

        return 'https://wa.me/'.$digitos.'?text='.rawurlencode($mensagem);
    }
}
