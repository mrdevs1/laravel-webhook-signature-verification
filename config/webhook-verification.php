
<?php

return [
    'secret' => env('WEBHOOK_SIGNING_SECRET'),

    'timestamp_tolerance' => (int) env(
        'WEBHOOK_TIMESTAMP_TOLERANCE',
        300
    ),

    'replay_ttl' => (int) env(
        'WEBHOOK_REPLAY_TTL',
        600
    ),
];
