<?php

return [
    'timezone' => 'Asia/Tashkent',
    'low_sample_threshold' => null,
    // Shared category IDs; extend employment/income only from an authoritative profile catalogue.
    'categories' => [
        'gender' => ['female', 'male'],
        'age_group' => ['18-24', '25-34', '35-44', '45-54'],
        'employment' => [],
        'income_band' => [],
        'device_type' => ['mobile', 'desktop', 'tablet'],
        'channel' => ['dialog_link', 'email', 'qr'],
    ],
];
