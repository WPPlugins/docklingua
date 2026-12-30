<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml\Steps;

use DockLingua\Content\ElementMeta;
use DockLingua\Migration\SingleStep;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB -- One-off copy of post meta.

final class DuplicatesStep extends SingleStep
{
    private const SOURCE_KEY = '_icl_lang_duplicate_of';

    public function id(): string
    {
        return 'duplicates';
    }

    public function label(): string
    {
        return __('Linked copies', 'docklingua');
    }

    public function description(): string
    {
        return __('Translations that repeat the original and follow its changes until someone edits them.', 'docklingua');
    }

    public function total(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i AS meta INNER JOIN %i AS post ON post.ID = meta.post_id WHERE meta.meta_key = %s',
            $wpdb->postmeta,
            $wpdb->posts,
            self::SOURCE_KEY
        ));
    }

    protected function import(): void
    {
        global $wpdb;

        $wpdb->delete($wpdb->postmeta, ['meta_key' => ElementMeta::DUPLICATE_OF]);
        $wpdb->query($wpdb->prepare(
            'INSERT INTO %i (post_id, meta_key, meta_value) SELECT post_id, %s, meta_value FROM %i WHERE meta_key = %s',
            $wpdb->postmeta,
            ElementMeta::DUPLICATE_OF,
            $wpdb->postmeta,
            self::SOURCE_KEY
        ));
    }
}
