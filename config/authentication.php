<?php

return [
    'email_verification_method' => env('AUTH_EMAIL_VERIFICATION_METHOD', 'code'),
    'email_enabled' => (bool) env('AUTH_EMAIL_ENABLED', true),
    'require_verified_email' => (bool) env('AUTH_REQUIRE_VERIFIED_EMAIL', true),
];
