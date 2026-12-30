<?php

declare(strict_types=1);

namespace DockLingua\Admin\Screens;

defined('ABSPATH') || exit;

/**
 * A tab with a form. The nonce and the permissions are checked before save() is called.
 */
interface SavableScreen extends Screen
{
    /**
     * Names of the form fields save() reads. Only these are taken from the request.
     *
     * @return list<string>
     */
    public function fields(): array;

    /**
     * @param array<string, mixed> $input Unslashed form data, every value passed through sanitize_text_field().
     * @return string Message for the administrator.
     */
    public function save(array $input): string;
}
