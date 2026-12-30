<?php

declare(strict_types=1);

namespace DockLingua\Admin;

defined('ABSPATH') || exit;

/**
 * Page links under long tables.
 */
final class Pagination
{
    public static function current(): int
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Chooses the page to display.
        return max(1, isset($_GET['paged']) ? absint($_GET['paged']) : 1);
    }

    public static function render(int $total, int $perPage, string $label): void
    {
        $links = paginate_links([
            'base' => add_query_arg('paged', '%#%'),
            'format' => '',
            'total' => (int) ceil($total / $perPage),
            'current' => self::current(),
            'prev_text' => __('Previous', 'docklingua'),
            'next_text' => __('Next', 'docklingua'),
        ]);

        if (is_string($links) && $links !== '') {
            printf('<nav class="docklingua-pages" aria-label="%s">%s</nav>', esc_attr($label), wp_kses_post($links));
        }
    }
}
