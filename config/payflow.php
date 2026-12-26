<?php

return [
    'payments' => [
        'razorpay' => [
            'key_id' => env('RAZORPAY_KEY_ID', 'rzp_test_demo'),
            'key_secret' => env('RAZORPAY_KEY_SECRET', 'rzp_test_secret'),
            'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET', 'rzp_webhook_secret'),
        ],
        'cashfree' => [
            'app_id' => env('CASHFREE_APP_ID', 'cf_test_app'),
            'secret_key' => env('CASHFREE_SECRET_KEY', 'cf_test_secret'),
            'webhook_secret' => env('CASHFREE_WEBHOOK_SECRET', 'cf_webhook_secret'),
        ],
        'phonepe' => [
            'merchant_id' => env('PHONEPE_MERCHANT_ID', 'PGTESTPAYUAT'),
            'salt_key' => env('PHONEPE_SALT_KEY', 'phonepe_test_salt_key'),
            'salt_index' => env('PHONEPE_SALT_INDEX', '1'),
        ],
        'zaakpay' => [
            'merchant_id' => env('ZAAKPAY_MERCHANT_ID', 'zaak_test_merchant'),
            'secret_key' => env('ZAAKPAY_SECRET_KEY', 'zaak_test_secret'),
        ],
    ],
    'shipping' => [
        'shiprocket' => [
            'token' => env('SHIPROCKET_WEBHOOK_TOKEN', 'shiprocket_test_token'),
        ],
        'ekart' => [
            'secret' => env('EKART_WEBHOOK_SECRET', 'ekart_test_secret'),
        ],
    ],
];
