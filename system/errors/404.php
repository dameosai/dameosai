<?php
require_once __DIR__ . '/render.php';

render_error_page(
    404,
    'This page wandered off.',
    'The link may be broken, or the page has moved. Let’s get you back to somewhere familiar.',
    '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M4.2 3.2a1 1 0 0 1 1.24-.22l15 8a1 1 0 0 1-.16 1.83l-6.1 1.75-2.6 5.8a1 1 0 0 1-1.88-.18L3.96 4.44a1 1 0 0 1 .24-1.24z"/></svg>',
    'Back to home',
    '/'
);
