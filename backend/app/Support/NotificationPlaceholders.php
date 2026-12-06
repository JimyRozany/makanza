<?php

namespace App\Support;

/** Template keys and their placeholder whitelists (DATABASE.md #35). Unknown placeholders are rejected. */
class NotificationPlaceholders
{
    /** @var array<string, list<string>> */
    public const KEYS = [
        'broadcast.announcement' => ['name', 'platform_name'],
        'booking.requested' => ['name', 'listing_title'],
        'booking.accepted' => ['name', 'listing_title'],
        'payment.overdue' => ['name', 'amount', 'due_date'],
    ];

    /** @return list<string> */
    public static function allowed(string $key): array
    {
        return self::KEYS[$key] ?? [];
    }

    /** @return list<string> every {{ ... }} token found in the text, trimmed */
    public static function extract(string $text): array
    {
        preg_match_all('/\{\{\s*([^{}]*?)\s*\}\}/u', $text, $matches);

        return array_values(array_unique($matches[1]));
    }

    /** @return list<string> tokens that are not in the key's whitelist */
    public static function unknown(string $key, string ...$texts): array
    {
        $allowed = self::allowed($key);

        return array_values(array_diff(array_unique(array_merge(...array_map(self::extract(...), $texts))), $allowed));
    }

    /** @param array<string, string> $vars */
    public static function render(string $text, array $vars): string
    {
        return (string) preg_replace_callback('/\{\{\s*([^{}]*?)\s*\}\}/u', fn (array $m): string => $vars[$m[1]] ?? '', $text);
    }
}
