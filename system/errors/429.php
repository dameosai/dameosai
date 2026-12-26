<?php
require_once __DIR__ . '/render.php';

render_error_page(
    429,
    'Too many requests.',
    'You have made too many requests in a short time. Please pause for a moment and try again.',
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M10 9v6M14 9v6"/></svg>',
    'Try again',
    '',
    'Back to home',
    '/'
);
