<?php

return [

    'kavenegar' => [
        // Official host (kavenegar.com/rest.html): https://api.kavenegar.com/v1/{API-KEY}/{scope}/{method}.json
        'api' => 'https://api.kavenegar.com',

        // Only the e2e and testing environments may point the driver at a local mock. In any other
        // environment this value is ignored, so a misconfigured server cannot send the API key elsewhere.
        'test_api' => env('SMS_NOTIFICATIONS_KAVENEGAR_TEST_API'),

        'connect_timeout' => (int) env('SMS_NOTIFICATIONS_KAVENEGAR_CONNECT_TIMEOUT', 5),

        'timeout' => (int) env('SMS_NOTIFICATIONS_KAVENEGAR_TIMEOUT', 15),

        // Kavenegar reports by localid for 12 hours only; after that an unknown send is left for review.
        'localid_lookback_hours' => 12,
    ],

    'ippanel' => [
        // IPPanel REST (github.com/ippanel/php-rest-sdk, \IPPanel\Client::ENDPOINT).
        'api' => 'https://api2.ippanel.com/api/v1',

        // As for Kavenegar: honoured only in the local, e2e and testing environments.
        'test_api' => env('SMS_NOTIFICATIONS_IPPANEL_TEST_API'),

        'connect_timeout' => (int) env('SMS_NOTIFICATIONS_IPPANEL_CONNECT_TIMEOUT', 5),

        'timeout' => (int) env('SMS_NOTIFICATIONS_IPPANEL_TIMEOUT', 15),
    ],

    // Kavenegar: 4000 characters on domestic lines, 1800 on others. The smaller limit is used.
    'max_message_length' => 1800,

];
