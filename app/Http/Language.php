<?php

declare(strict_types=1);

namespace App\Http;

/**
 * The language a visitor has chosen with the flags at the top, English if they haven't chosen any.
 *
 * Everything is written in English: the templates, the game data and what's saved in drafts and games. Texts are only
 * translated when they're shown, with t(). The English text is the key in data/{language}/*.json, so a text that was
 * changed or added shows up in English until someone translates it, and never with an outdated translation.
 */
final class Language
{
    /** js/nav.js writes it */
    public const COOKIE = 'language';
    public const DEFAULT = 'en';
    public const ALL = ['en' => 'English', 'de' => 'Deutsch'];

    private const FILES = ['factions', 'names', 'cards', 'interface'];
    /** What the scripts of the pages need */
    private const SCRIPT_FILES = ['factions', 'scripts'];

    private const FLAGS = [
        'en' => '<path fill="#012169" d="M0 0h60v40H0z"/><path stroke="#fff" stroke-width="8" d="M0 0l60 40M60 0L0 40"/><path stroke="#c8102e" stroke-width="3" d="M0 0l60 40M60 0L0 40"/><path stroke="#fff" stroke-width="14" d="M30 0v40M0 20h60"/><path stroke="#c8102e" stroke-width="8" d="M30 0v40M0 20h60"/>',
        'de' => '<path d="M0 0h60v14H0z"/><path fill="#d00" d="M0 13.3h60V27H0z"/><path fill="#ffce00" d="M0 26.7h60V40H0z"/>',
    ];

    private static ?string $fixed = null;
    /** @var array<string, array<string, string>> by language */
    private static array $texts = [];

    public static function current(): string
    {
        $chosen = self::$fixed ?? $_COOKIE[self::COOKIE] ?? null;

        return is_string($chosen) && isset(self::ALL[$chosen]) ? $chosen : self::DEFAULT;
    }

    /** Ignores what the visitor has chosen. Null goes back to that. */
    public static function use(?string $language): void
    {
        self::$fixed = $language;
    }

    /**
     * Words with several meanings can have a note behind a line: "Warfare|color" is a color of technologies,
     * "Warfare" the strategy card. The note is never shown.
     */
    public static function translate(string $text): string
    {
        return self::texts()[$text] ?? explode('|', $text, 2)[0];
    }

    /**
     * Translates every part of a list like "1 carrier, 2 cruisers" on its own
     */
    public static function translateList(string $list): string
    {
        if (isset(self::texts()[$list])) {
            return self::texts()[$list];
        }

        $parts = preg_split('/(, | \/ )/', $list, flags: PREG_SPLIT_DELIM_CAPTURE) ?: [];

        return implode('', array_map(function (string $part): string {
            preg_match('/^(\d+ )?(.*)$/s', $part, $match);

            return $match[1] . self::translate($match[2]);
        }, $parts));
    }

    /** @return array<string, string> translations by English text, for t() in js/nav.js */
    public static function forScripts(): array
    {
        return self::read(self::current(), self::SCRIPT_FILES);
    }

    public static function flag(string $language): string
    {
        return '<svg class="flag" viewBox="0 0 60 40" aria-hidden="true">' . self::FLAGS[$language] . '</svg>';
    }

    /** @return array<string, string> */
    private static function texts(): array
    {
        return self::$texts[self::current()] ??= self::read(self::current(), self::FILES);
    }

    /**
     * @param array<string> $files
     *
     * @return array<string, string>
     */
    private static function read(string $language, array $files): array
    {
        if ($language == self::DEFAULT) {
            return [];
        }

        return array_merge(...array_map(fn (string $file) => json_decode(
            (string) file_get_contents(__DIR__ . '/../../data/' . $language . '/' . $file . '.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        ), $files));
    }
}
