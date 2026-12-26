<?php

namespace LaveroAdmin\Admin\Translations\Contracts;

interface LocaleManagerContract
{
    /**
     * Get all configured content locales (enabled and disabled).
     *
     * @return array<string, array<string, mixed>>
     */
    public function all(): array;

    /**
     * Get only enabled content locales.
     *
     * @return array<string, array<string, mixed>>
     */
    public function enabled(): array;

    /**
     * Get enabled locale codes.
     *
     * @return array<int, string>
     */
    public function codes(): array;

    /**
     * Check if a locale code exists and is enabled.
     */
    public function has(string $locale): bool;

    /**
     * Get metadata for a specific locale code.
     *
     * @return array<string, mixed>|null
     */
    public function get(string $locale): ?array;

    /**
     * Get the configured default content locale.
     */
    public function defaultLocale(): string;

    /**
     * Get the configured fallback content locale.
     */
    public function fallbackLocale(): string;

    /**
     * Get the active content locale (independent from app.locale).
     */
    public function current(): string;

    /**
     * Set the active content locale without changing app.locale.
     */
    public function setCurrent(string $locale): void;

    /**
     * Reset the active content locale to the default content locale.
     */
    public function resetCurrent(): void;

    /**
     * Temporarily execute a callback with a specific content locale.
     *
     * @param callable $callback
     *
     * @return mixed
     */
    public function withLocale(string $locale, callable $callback);
}
