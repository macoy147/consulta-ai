<?php

return [
    'email_enabled' => (bool) env('AUTH_EMAIL_ENABLED', false),
    'require_verified_email' => (bool) env('AUTH_REQUIRE_VERIFIED_EMAIL', false),
];
