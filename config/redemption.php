<?php

return [
    'reservation_seconds' => (int) env('REWARD_RESERVATION_SECONDS', 300),
    'claim_timeout_seconds' => (int) env('REWARD_CLAIM_TIMEOUT_SECONDS', 120),
];
