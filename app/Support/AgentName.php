<?php

namespace App\Support;

use InvalidArgumentException;
use Normalizer;

/**
 * Agent names are a public identity. Fold with trim + NFKC, then a
 * lowercase claim key for uniqueness. After folding, Latin letters
 * (including diacritics), digits, `._~-`, and single inner spaces are
 * allowed. Control, format, bidi, and non-Latin scripts are refused so
 * a lookalike cannot sit next to Miyu.
 */
final class AgentName
{
    /**
     * Trim and NFKC-fold. Empty when nothing remains.
     */
    public static function fold(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        if (class_exists(Normalizer::class)) {
            $normalized = Normalizer::normalize($value, Normalizer::FORM_KC);
            if (is_string($normalized)) {
                $value = trim($normalized);
            }
        }

        return $value;
    }

    /**
     * Unique-index key: UTF-8 lower case of the folded name.
     */
    public static function claim(string $value): string
    {
        return mb_strtolower(self::fold($value), 'UTF-8');
    }

    /**
     * Display form stored on the agent. Refuses empty, control, zero-width,
     * bidi, mixed/non-Latin scripts, and doubled or edge spaces.
     *
     * @throws InvalidArgumentException
     */
    public static function display(string $value): string
    {
        $folded = self::fold($value);

        if ($folded === '' || ! self::isSafe($folded)) {
            throw new InvalidArgumentException('This name contains characters that are not allowed.');
        }

        return $folded;
    }

    public static function isSafe(string $folded): bool
    {
        if ($folded === '') {
            return false;
        }

        if (preg_match('/\p{C}/u', $folded) === 1) {
            return false;
        }

        return preg_match('/^[\p{Latin}0-9._~-]+(?: [\p{Latin}0-9._~-]+)*$/u', $folded) === 1;
    }
}
