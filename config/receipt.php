<?php

return [
    'name' => env('RECEIPT_RESTAURANT_NAME', env('APP_NAME', 'Restaurant Ordering System')),
    'address' => env('RECEIPT_RESTAURANT_ADDRESS'),
    'phone' => env('RECEIPT_RESTAURANT_PHONE'),
    'website' => env('RECEIPT_RESTAURANT_WEBSITE'),
    'footer' => env('RECEIPT_FOOTER', 'Thank you for dining with us!'),
];
