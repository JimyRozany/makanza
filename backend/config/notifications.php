<?php

return [
    // Recipients guard: a single broadcast may never address more users than this.
    'max_recipients' => (int) env('NOTIFICATIONS_MAX_RECIPIENTS', 5000),
];
