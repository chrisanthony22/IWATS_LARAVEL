<?php

return [
    // User type IDs that always have full access (comma-separated in .env: ADMIN_USERTYPE_IDS=1)
    'admin_type_ids' => array_map('intval', array_filter(explode(',', (string) env('ADMIN_USERTYPE_IDS', '')))),

    // User type ID(s) of the OIC 2, who may change a Sales Transmittal to Received (comma-separated in .env: OIC2_USERTYPE_IDS=7)
    'oic2_type_ids' => array_map('intval', array_filter(explode(',', (string) env('OIC2_USERTYPE_IDS', '')))),
];