<?php

declare(strict_types=1);

// Only the rules the application uses. Add a rule's message, in all four locales, with its first use.
return [
    'confirmed' => 'Die Bestätigung von :attribute stimmt nicht überein.',
    'current_password' => 'Das Passwort ist falsch.',
    'email' => 'Das Feld :attribute muss eine gültige E-Mail-Adresse sein.',
    'lowercase' => 'Das Feld :attribute muss in Kleinbuchstaben geschrieben sein.',
    'max' => [
        'string' => 'Das Feld :attribute darf höchstens :max Zeichen lang sein.',
    ],
    'min' => [
        'string' => 'Das Feld :attribute muss mindestens :min Zeichen lang sein.',
    ],
    'password' => [
        'letters' => 'Das Feld :attribute muss mindestens einen Buchstaben enthalten.',
        'mixed' => 'Das Feld :attribute muss mindestens einen Groß- und einen Kleinbuchstaben enthalten.',
        'numbers' => 'Das Feld :attribute muss mindestens eine Zahl enthalten.',
        'symbols' => 'Das Feld :attribute muss mindestens ein Sonderzeichen enthalten.',
        'uncompromised' => 'Das angegebene :attribute ist in einem Datenleck aufgetaucht. Bitte wählen Sie ein anderes :attribute.',
    ],
    'required' => 'Das Feld :attribute ist erforderlich.',
    'string' => 'Das Feld :attribute muss ein Text sein.',
    'unique' => 'Dieser Wert für :attribute ist bereits vergeben.',
    'attributes' => [
        'email' => 'E-Mail-Adresse',
        'password' => 'Passwort',
        'current_password' => 'aktuelles Passwort',
        'name' => 'Name',
        'code' => 'Code',
    ],
];
