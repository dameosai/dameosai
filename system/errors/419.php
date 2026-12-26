<?php
require_once __DIR__ . '/render.php';

render_error_page(
    419,
    'Your session expired.',
    'For your security, this form or session timed out. Refresh the page and try again.',
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/></svg>',
    'Refresh page',
    '',
    'Back to home',
    '/'
);
