<?php

declare(strict_types=1);

return [
    /*
     * The token a deploy sends to the reset address of every site (ADR-0021 item 5.6). It lives in
     * the server-side settings file only. Empty refuses every reset.
     */
    'token' => (string) env('DEPLOY_TOKEN', ''),
];
