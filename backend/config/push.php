<?php

return [
    // `log` writes a line per push (never the token); `null` discards. A real provider is open question Q28.
    'driver' => env('PUSH_DRIVER', 'log'),

    // Maximum active device tokens per user.
    'max_devices_per_user' => (int) env('PUSH_MAX_DEVICES_PER_USER', 20),
];
