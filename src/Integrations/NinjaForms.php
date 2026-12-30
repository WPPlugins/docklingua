<?php

declare(strict_types=1);

namespace DockLingua\Integrations;

use DockLingua\Language\LanguageContext;
use DockLingua\Language\LanguageRepository;
use DockLingua\Strings\StringRepository;
use DockLingua\Strings\StringTranslator;
use DockLingua\Support\Module;

defined('ABSPATH') || exit;

/**
 * Translates labels, messages and emails of Ninja Forms.
 */
final class NinjaForms implements Module
{
    private const IGNORED_TYPES = ['liststate', 'hidden', 'label'];

    private const TEXTS = [
        'title', 'label', 'placeholder', 'desc_text', 'help_text', 'input_limit_msg', 'processing_label', 'default', 'checked_value', 'unchecked_value',
        'custom_name_attribute', 'changeEmailErrorMsg', 'changeDateErrorMsg', 'confirmFieldErrorMsg', 'fieldNumberNumMinError', 'fieldNumberNumMaxError',
        'fieldNumberIncrementBy', 'formErrorsCorrectErrors', 'validateRequiredField', 'honeypotHoneypotError', 'fieldsMarkedRequired', 'unique_field_error',
        'not_logged_in_msg', 'sub_limit_msg',
    ];

    private const ACTION_TEXTS = [
        'email_subject' => 'email-subject',
        'email_message' => 'email-body',
        'success_msg' => 'success_msg',
    ];

    private string $formId = '';

    public function __construct(
        private readonly StringTranslator $translator,
        private readonly StringRepository $strings,
        private readonly LanguageContext $context,
        private readonly LanguageRepository $languages,
    ) {
    }

    public function register(): void
    {
        add_action('nf_get_form_id', $this->setForm(...));
        add_filter('ninja_forms_display_form_settings', $this->translateFormSettings(...), 10, 2);
        add_filter('ninja_forms_localize_fields', $this->translateField(...));
        add_filter('ninja_forms_run_action_settings', $this->translateAction(...), 5, 3);
        add_filter('ninja_forms_merge_label', $this->translateMergeLabel(...), 10, 3);
        add_action('ninja_forms_save_form', $this->registerForm(...));
    }

    public function setForm(mixed $formId): void
    {
        $this->formId = (string) $formId;
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public function translateFormSettings(array $settings, mixed $formId): array
    {
        $this->setForm($formId);

        foreach ($settings as $name => $value) {
            if (is_string($value) && $value !== '') {
                $settings[$name] = $this->translate('setting-' . $name) ?? $value;
            }
        }

        return $settings;
    }

    /**
     * @param array<string, mixed> $field
     * @return array<string, mixed>
     */
    public function translateField(array $field): array
    {
        $settings = $field['settings'] ?? null;

        if ($this->formId === '' || !is_array($settings) || in_array($settings['type'] ?? '', self::IGNORED_TYPES, true)) {
            return $field;
        }

        $field['settings'] = $this->translateFieldSettings($settings, (string) ($field['id'] ?? $settings['id'] ?? ''));

        if (($settings['type'] ?? '') === 'repeater') {
            $field['settings']['fields'] = array_map(
                fn (array $nested): array => $this->translateFieldSettings($nested, (string) ($nested['id'] ?? '')),
                (array) ($settings['fields'] ?? [])
            );
        }

        return $field;
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public function translateAction(array $settings, mixed $formId, mixed $actionId): array
    {
        $this->setForm($formId);

        $language = isset($settings['to']) ? $this->recipientLanguage((string) $settings['to']) : $this->context->currentOrDefault();

        foreach (self::ACTION_TEXTS as $key => $name) {
            if (!empty($settings[$key])) {
                $settings[$key] = $this->translate("{$name}-action-{$actionId}", $language) ?? $settings[$key];
            }
        }

        return $settings;
    }

    /**
     * @param array<string, mixed> $field
     */
    public function translateMergeLabel(mixed $label, array $field, mixed $formId): mixed
    {
        $this->setForm($formId);

        return $this->translate('label-' . ($field['id'] ?? '')) ?? $label;
    }

    public function registerForm(mixed $formId): void
    {
        $this->setForm($formId);

        $form = Ninja_Forms()->form($formId);

        $this->registerTexts($form->get()->get_settings(), static fn (string $name): string => 'setting-' . $name);

        foreach ($form->get_fields() as $field) {
            if (!in_array($field->get_setting('type'), self::IGNORED_TYPES, true)) {
                $this->registerTexts($field->get_settings(), static fn (string $name): string => $name . '-' . $field->get_id());
                $this->registerOptions((array) $field->get_setting('options'), (string) $field->get_id());
            }
        }

        foreach ($form->get_actions() as $action) {
            foreach (self::ACTION_TEXTS as $key => $name) {
                $value = $action->get_setting($key);

                if (is_string($value) && $value !== '') {
                    $this->strings->register($this->domain(), "{$name}-action-{$action->get_id()}", $value);
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function translateFieldSettings(array $settings, string $fieldId): array
    {
        foreach ($settings as $name => $value) {
            if (is_string($value) && $value !== '') {
                $settings[$name] = $this->translate("{$name}-{$fieldId}") ?? $value;
            }
        }

        foreach ((array) ($settings['options'] ?? []) as $index => $option) {
            if (is_array($option) && isset($option['label'])) {
                $settings['options'][$index]['label'] = $this->translate("label-{$fieldId}-option-{$index}") ?? $option['label'];
            }
        }

        return $settings;
    }

    /**
     * @param array<string, mixed> $settings
     * @param callable(string): string $naming
     */
    private function registerTexts(array $settings, callable $naming): void
    {
        foreach (self::TEXTS as $name) {
            if (is_string($settings[$name] ?? null) && $settings[$name] !== '') {
                $this->strings->register($this->domain(), $naming($name), $settings[$name]);
            }
        }
    }

    /**
     * @param array<int|string, mixed> $options
     */
    private function registerOptions(array $options, string $fieldId): void
    {
        foreach ($options as $index => $option) {
            if (is_array($option) && is_string($option['label'] ?? null) && $option['label'] !== '') {
                $this->strings->register($this->domain(), "label-{$fieldId}-option-{$index}", $option['label']);
            }
        }
    }

    private function translate(string $name, ?string $language = null): ?string
    {
        return $this->translator->byName($this->domain(), $name, $language);
    }

    private function domain(): string
    {
        return 'ninja-forms-' . $this->formId;
    }

    /**
     * Registered users get emails in the language of their account.
     */
    private function recipientLanguage(string $recipient): string
    {
        $email = in_array($recipient, ['{system:admin_email}', '{wp:admin_email}'], true) ? (string) get_option('admin_email') : $recipient;
        $user = $recipient === '{wp:user_email}' ? wp_get_current_user() : get_user_by('email', $email);
        $locale = $user && $user->ID > 0 ? (string) get_user_meta($user->ID, 'locale', true) : '';

        return ($locale === '' ? null : $this->languages->byLocale($locale)?->code) ?? $this->context->currentOrDefault();
    }
}
