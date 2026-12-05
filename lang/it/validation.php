<?php

declare(strict_types=1);

// Only the rules the application uses. Add a rule's message, in all four locales, with its first use.
return [
    'confirmed' => 'La conferma del campo :attribute non corrisponde.',
    'current_password' => 'La password non è corretta.',
    'email' => 'Il campo :attribute deve essere un indirizzo e-mail valido.',
    'lowercase' => 'Il campo :attribute deve essere in minuscolo.',
    'max' => [
        'string' => 'Il campo :attribute non può superare :max caratteri.',
    ],
    'min' => [
        'string' => 'Il campo :attribute deve contenere almeno :min caratteri.',
    ],
    'password' => [
        'letters' => 'Il campo :attribute deve contenere almeno una lettera.',
        'mixed' => 'Il campo :attribute deve contenere almeno una lettera maiuscola e una minuscola.',
        'numbers' => 'Il campo :attribute deve contenere almeno un numero.',
        'symbols' => 'Il campo :attribute deve contenere almeno un simbolo.',
        'uncompromised' => 'Il valore di :attribute è comparso in una fuga di dati. Scelga un altro valore per :attribute.',
    ],
    'required' => 'Il campo :attribute è obbligatorio.',
    'string' => 'Il campo :attribute deve essere un testo.',
    'unique' => 'Il valore di :attribute è già in uso.',
    'attributes' => [
        'email' => 'indirizzo e-mail',
        'password' => 'password',
        'current_password' => 'password attuale',
        'name' => 'nome',
        'code' => 'codice',
    ],
];
