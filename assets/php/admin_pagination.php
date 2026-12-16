<?php
/**
 * In-memory pagination for existing admin collection queries.
 */
if (!function_exists('admin_paginate_items')) {
    function admin_paginate_items(array $items, string $parameter = 'page', int $perPage = 10): array
    {
        $total = count($items);
        $perPage = max(1, $perPage);
        $pages = max(1, (int)ceil($total / $perPage));
        $requestedPage = filter_var($_GET[$parameter] ?? 1, FILTER_VALIDATE_INT);
        $page = max(1, min($pages, $requestedPage === false ? 1 : (int)$requestedPage));
        $offset = ($page - 1) * $perPage;

        return [
            'items' => array_slice($items, $offset, $perPage),
            'total' => $total,
            'per_page' => $perPage,
            'page' => $page,
            'pages' => $pages,
            'parameter' => $parameter,
            'from' => $total > 0 ? $offset + 1 : 0,
            'to' => min($total, $offset + $perPage),
        ];
    }
}

if (!function_exists('admin_render_pagination')) {
    function admin_render_pagination(array $pagination): void
    {
        $total = (int)($pagination['total'] ?? 0);
        $page = (int)($pagination['page'] ?? 1);
        $pages = (int)($pagination['pages'] ?? 1);
        $parameter = (string)($pagination['parameter'] ?? 'page');
        $query = $_GET;

        echo '<div class="mt-5 flex flex-col gap-3 rounded-xl border border-slate-200/80 bg-white px-4 py-3 text-xs sm:flex-row sm:items-center sm:justify-between">';
        echo '<p class="text-slate-500">Showing <strong class="text-slate-800">' . (int)($pagination['from'] ?? 0) . '–' . (int)($pagination['to'] ?? 0) . '</strong> of <strong class="text-slate-800">' . $total . '</strong></p>';
        if ($pages > 1) {
            echo '<nav aria-label="Pagination" class="flex items-center gap-1">';
            if ($page > 1) {
                $query[$parameter] = $page - 1;
                echo '<a href="?' . h(http_build_query($query)) . '" class="mr-1 inline-flex h-9 items-center rounded-full border border-[#0066ff]/20 px-4 font-semibold text-[#0066ff] hover:bg-[#0066ff]/5">Previous</a>';
            }
            $start = max(1, min($page - 2, $pages - 4));
            $end = min($pages, $start + 4);
            for ($number = $start; $number <= $end; $number++) {
                $query[$parameter] = $number;
                $href = '?' . http_build_query($query);
                $active = $number === $page;
                echo '<a href="' . h($href) . '"' . ($active ? ' aria-current="page"' : '') . ' class="inline-flex h-9 min-w-9 items-center justify-center rounded-full px-3 font-semibold transition-colors ' . ($active ? 'bg-[#0066ff] text-white' : 'text-slate-600 hover:bg-[#0066ff]/10 hover:text-[#0066ff]') . '">' . $number . '</a>';
            }
            if ($page < $pages) {
                $query[$parameter] = $page + 1;
                echo '<a href="?' . h(http_build_query($query)) . '" class="ml-1 inline-flex h-9 items-center rounded-full border border-[#0066ff]/20 px-4 font-semibold text-[#0066ff] hover:bg-[#0066ff]/5">Next</a>';
            }
            echo '</nav>';
        }
        echo '</div>';
    }
}
