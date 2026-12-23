<?php

return [
    // The App API key, used by everything except the organization calls of app().
    // It can be left out when you only make those organization calls.
    'api_key' => env('ONESIGNAL_API_KEY'),
    // The Organization API key, used by app()->getAll(), get(), create() and update().
    // It can be left out when those calls are not used.
    'auth_key' => env('ONESIGNAL_AUTH_KEY'),
    // The default app ID for methods that get null.
    'app_id' => env('ONESIGNAL_APP_ID'),
];
