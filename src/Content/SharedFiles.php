<?php

declare(strict_types=1);

namespace DockLingua\Content;

use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRepository;
use DockLingua\Support\Module;

defined('ABSPATH') || exit;

/**
 * Translations of an image use one file, which has to survive until the last of them is deleted.
 */
final class SharedFiles implements Module
{
    /** @var array<string, true> */
    private array $protected = [];

    public function __construct(private readonly TranslationRepository $translations)
    {
    }

    public function register(): void
    {
        add_action('delete_attachment', $this->protect(...), 1);
        add_filter('wp_delete_file', $this->keepProtected(...), PHP_INT_MAX);
    }

    public function protect(int $attachmentId): void
    {
        $file = (string) get_post_meta($attachmentId, '_wp_attached_file', true);

        foreach ($file === '' ? [] : $this->translations->translations(ElementType::Post, $attachmentId) as $record) {
            if ($record->elementId !== $attachmentId && get_post_meta($record->elementId, '_wp_attached_file', true) === $file) {
                $this->protected += array_fill_keys($this->files($attachmentId), true);

                return;
            }
        }
    }

    public function keepProtected(mixed $file): mixed
    {
        return is_string($file) && isset($this->protected[wp_normalize_path($file)]) ? '' : $file;
    }

    /**
     * @return list<string> The uploaded file, its sizes and earlier edits.
     */
    private function files(int $attachmentId): array
    {
        $main = (string) get_attached_file($attachmentId, true);
        $metadata = (array) wp_get_attachment_metadata($attachmentId, true);
        $backups = (array) get_post_meta($attachmentId, '_wp_attachment_backup_sizes', true);

        $names = array_merge(
            [basename($main), $metadata['original_image'] ?? '', $metadata['thumb'] ?? ''],
            array_column((array) ($metadata['sizes'] ?? []), 'file'),
            array_column($backups, 'file')
        );

        return array_map(static fn (string $name): string => wp_normalize_path(dirname($main) . '/' . $name), array_filter($names));
    }
}
