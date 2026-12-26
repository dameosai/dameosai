<?php
require_once __DIR__ . '/render.php';

render_error_page(
    401,
    'Sign in required.',
    'You need to be signed in with a valid account to access this page.',
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>',
    'Sign in',
    '/auth/login',
    'Back to home',
    '/'
);
