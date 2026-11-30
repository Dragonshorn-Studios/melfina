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
    public const MAX_LENGTH = 255;

    /**
     * Trim and NFKC-fold. Empty when nothing remains.
     */
    public static function fold(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        if (! class_exists(Normalizer::class)) {
            throw new InvalidArgumentException('This name contains characters that are not allowed.');
        }

        try {
            $normalized = Normalizer::normalize($value, Normalizer::FORM_KC);
        } catch (\Throwable) {
            throw new InvalidArgumentException('This name contains characters that are not allowed.');
        }

        if (! is_string($normalized)) {
            throw new InvalidArgumentException('This name contains characters that are not allowed.');
        }

        return trim($normalized);
    }

    /**
     * Unique-index key: UTF-8 lower case of the folded name.
     */
    public static function claim(string $value): string
    {
        $claim = mb_strtolower(self::fold($value), 'UTF-8');

        if (mb_strlen($claim) > self::MAX_LENGTH) {
            throw new InvalidArgumentException('This name contains characters that are not allowed.');
        }

        return $claim;
    }

    /**
     * Display form stored on the agent. Refuses empty, control, zero-width,
     * bidi, mixed/non-Latin scripts, doubled or edge spaces, and names
     * that expand past {@see MAX_LENGTH} under NFKC or case-fold.
     *
     * @throws InvalidArgumentException
     */
    public static function display(string $value): string
    {
        $folded = self::fold($value);

        if ($folded === '' || ! self::isSafe($folded) || mb_strlen($folded) > self::MAX_LENGTH) {
            throw new InvalidArgumentException('This name contains characters that are not allowed.');
        }

        $claim = mb_strtolower($folded, 'UTF-8');
        if (mb_strlen($claim) > self::MAX_LENGTH) {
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
