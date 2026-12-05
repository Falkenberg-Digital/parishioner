<?php

declare(strict_types=1);

// Shipped locales (ADR-0010) and the generated catalogues (ADR-0012, ADR-0013). Read by the
// application and by bin/check-translations, so it must not call env().
return [
    // English is the source and fallback catalogue; every key exists in every shipped locale.
    'shipped' => ['en', 'de', 'fr', 'it'],

    // Test-only pseudo-locale: English lengthened by 40 % and wrapped in markers. Served only
    // outside production, for the length checks of the end-to-end smoke journeys.
    'pseudo' => 'en_XA',

    // Regional catalogues generated from a shipped one: Swiss German replaces the sharp s.
    'regional' => ['de_CH' => 'de'],

    // Region of the walking skeleton until tenants carry their own region (ADR-0013).
    'default_region' => 'CH',
];
