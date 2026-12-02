<?php

// Mensagens usadas pelo sistema. As que não estiverem aqui caem no inglês (APP_FALLBACK_LOCALE=en).
return [
    'required' => 'Preencha o campo :attribute.',
    'string' => 'O campo :attribute deve ser um texto.',
    'email' => 'Informe um e-mail válido.',
    'confirmed' => 'A confirmação de :attribute não confere.',
    'current_password' => 'A senha atual está incorreta.',
    'max' => [
        'string' => 'O campo :attribute deve ter no máximo :max caracteres.',
    ],
    'min' => [
        'string' => 'O campo :attribute deve ter no mínimo :min caracteres.',
    ],
    'password' => [
        'letters' => 'A senha deve ter pelo menos uma letra.',
        'mixed' => 'A senha deve ter letras maiúsculas e minúsculas.',
        'numbers' => 'A senha deve ter pelo menos um número.',
        'symbols' => 'A senha deve ter pelo menos um símbolo.',
        'uncompromised' => 'Esta senha apareceu em vazamentos de dados. Escolha outra.',
    ],

    'attributes' => [
        'name' => 'nome',
        'email' => 'e-mail',
        'password' => 'senha',
        'current_password' => 'senha atual',
        'code' => 'código',
        'recovery_code' => 'código de recuperação',
    ],
];
