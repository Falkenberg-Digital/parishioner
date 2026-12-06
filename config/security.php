<?php

declare(strict_types=1);

// Origins outside the system that its pages may contact (NFR-PRIV-009, ADR-0042 item 8). Empty: the
// pages load and send everything to the system's own origin. An entry is added by decision only.
return [
    'external_origins' => [],
];
