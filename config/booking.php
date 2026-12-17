<?php

return [
    // Agents that may book a departure that has already left
    'late_agents' => [
        'ISLAND WATER', 'BATANGAS MARSHALLANE', 'BATANGAS TICKETING OFFICE', 'PGOS BALATERO',
        'PUERTO GALERA ONLINE SERVICES', 'PGOS BATANGAS', 'ABRA TICKETING OFFICE', 'BALATERO TICKETING OFFICE',
        'Relx Island Water','IWR', 'ISLAND WATER COMPLIMENTARY',
        'ISLAND WATER WEBSITE', 
    ],

    // Other agents must book at least this many minutes before departure (same day only)
    'min_minutes' => 60,

    // Trips whose vehicle categories keep their own HelperCount (others allow 2)
    'helper_trip_ids' => [15, 16],

    // Passenger types that need NO ID file and NO ID number (upper case)
    'no_id_types' => ['REGULAR', 'REGULAR TC', 'REGULAR BC'],

    // Passenger types that need an ID file but no ID number (upper case)
    'file_only_types' => ['CHILD', 'INFANT/TODDLER'],
];