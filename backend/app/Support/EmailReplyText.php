<?php

namespace App\Support;

/**
 * Keeps only what the customer just wrote from an email reply: the quoted earlier messages and
 * the signature separator are cut, because the conversation already has them.
 */
final class EmailReplyText
{
    /** Lines that start the quoted part in the common mail apps. */
    private const QUOTE_HEADERS = [
        '/^On .+wrote:\s*$/i',                       // Gmail, Apple Mail
        '/^-{2,}\s*Original Message\s*-{2,}/i',      // Outlook
        '/^From:\s.+/i',                              // Outlook web, forwarded headers
        '/^_{10,}\s*$/',                              // Outlook divider
    ];

    public static function clean(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $kept = [];

        foreach (explode("\n", $text) as $line) {
            $trimmed = trim($line);

            if ($trimmed === '--' || self::startsQuote($trimmed)) {
                break;
            }

            if (str_starts_with($trimmed, '>')) {
                continue;
            }

            $kept[] = rtrim($line);
        }

        $clean = trim(implode("\n", $kept));

        // Better to keep the whole text than to save an empty message.
        return $clean === '' ? trim($text) : $clean;
    }

    private static function startsQuote(string $line): bool
    {
        foreach (self::QUOTE_HEADERS as $pattern) {
            if (preg_match($pattern, $line) === 1) {
                return true;
            }
        }

        return false;
    }
}
