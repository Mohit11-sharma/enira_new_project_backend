<?php

return [
    /*
    |--------------------------------------------------------------------------
    | EasyBuzz Payment Gateway Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for EasyBuzz payment gateway.
    | This file contains the settings for both test and production environments.
    |
    */

    'key' => env('EASYBUZZ_KEY'),
    
    'salt' => env('EASYBUZZ_SALT'),
    
    'env' => env('EASYBUZZ_ENV', 'test'),
    
    'base_url' => env('EASYBUZZ_URL', 'https://testpay.easebuzz.in/'),
    
    'success_url' => env('EASYBUZZ_SUCCESS_URL', 'http://localhost:3000/checkout/success'),
    
    'failure_url' => env('EASYBUZZ_FAILURE_URL', 'http://localhost:3000/checkout/failure'),
    
    'cancel_url' => env('EASYBUZZ_CANCEL_URL', 'http://localhost:3000/checkout/cancel'),

    /*
    |--------------------------------------------------------------------------
    | Production URLs
    |--------------------------------------------------------------------------
    |
    | These are the production URLs for EasyBuzz
    |
    */
    'production_url' => 'https://pay.easebuzz.in/',
    
    /*
    |--------------------------------------------------------------------------
    | Test URLs
    |--------------------------------------------------------------------------
    |
    | These are the test URLs for EasyBuzz
    |
    */
    'test_url' => 'https://testpay.easebuzz.in/',

];