<?php

namespace App\Support;

use Illuminate\Validation\Rules\Regex;
use Illuminate\Support\Str;

class Slug
{
    private const MAX_LENGTH = 60;
    private const PATTERN = '/\A(?=.{1,60}\z)[a-z0-9]+(?:-[a-z0-9]+)*\z/';
    private const KNOWN_BROKEN_SLUGS = [
        'm-dico-pillow' => 'medico-pillow',
        'top-relax-matelas-visco-lastique' => 'top-relax-matelas-viscoelastique',
        'oreiller-orthop-dique-relax-pillow' => 'oreiller-orthopedique-relax-pillow',
    ];

    public static function make(string $value): string
    {
        $value = strtr($value, ['œ' => 'oe', 'Œ' => 'Oe', 'æ' => 'ae', 'Æ' => 'Ae']);

        return self::limit(Str::slug(self::withoutArabic(str_replace('+', '-plus-', $value)), '-', 'fr'));
    }

    public static function normalizeExisting(string $slug, ?string $name = null): string
    {
        if (isset(self::KNOWN_BROKEN_SLUGS[$slug])) {
            $nameSlug = $name === null ? '' : self::make($name);
            if ($nameSlug === self::KNOWN_BROKEN_SLUGS[$slug]) {
                return $nameSlug;
            }

            return self::KNOWN_BROKEN_SLUGS[$slug];
        }

        if ($name !== null && str_contains($name, '+')) {
            $normalizedSlug = self::make($slug);
            $nameSlug = self::make($name);
            $nameWithoutPlusSlug = self::make(str_replace('+', ' ', $name));

            if (
                $nameSlug !== $nameWithoutPlusSlug
                && $nameWithoutPlusSlug !== ''
                && str_ends_with($normalizedSlug, $nameWithoutPlusSlug)
            ) {
                $prefix = substr($normalizedSlug, 0, -strlen($nameWithoutPlusSlug));

                return self::limit($prefix . $nameSlug);
            }
        }

        if (self::isValid($slug)) {
            return $slug;
        }

        return self::make($slug);
    }

    public static function legacy(string $value): string
    {
        return self::make($value);
    }

    public static function unique(string $value, callable $exists): string
    {
        $base = self::make($value) ?: 'page';
        $candidate = $base;
        $suffix = 2;

        while ($exists($candidate)) {
            $suffixText = "-{$suffix}";
            $candidate = self::limit($base, self::MAX_LENGTH - strlen($suffixText)) . $suffixText;
            $suffix++;
        }

        return $candidate;
    }

    public static function validationRule(): Regex
    {
        return new Regex(self::PATTERN);
    }

    public static function isValid(string $value): bool
    {
        return preg_match(self::PATTERN, $value) === 1;
    }

    private static function withoutArabic(string $value): string
    {
        return preg_replace('/\p{Arabic}+/u', '-', $value) ?? $value;
    }

    private static function limit(string $value, int $maxLength = self::MAX_LENGTH): string
    {
        return rtrim(substr($value, 0, $maxLength), '-');
    }
}
