<?php

return [

    'usgs' => [
        'url' => env(
            'USGS_API_URL',
            'https://earthquake.usgs.gov/fdsnws/event/1/query'
        ),

        'timeout' => 20,
        'retry_attempts' => 3,
        'retry_delay' => 500,
    ],

    'sync' => [
        'default_limit' => 100,
        'max_limit' => 1000,
        'batch_size' => 500,
    ],

];
