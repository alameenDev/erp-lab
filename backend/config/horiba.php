<?php

return [
    // Comma-separated HORIBA device IDs approved by their laboratory for ages 1 day through 17 years.
    // Empty by default; do not enable until the laboratory validates the age-specific intervals.
    'approved_expanded_device_ids' => env('HORIBA_EXPANDED_APPROVED_DEVICE_IDS', ''),
];
