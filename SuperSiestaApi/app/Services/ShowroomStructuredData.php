<?php

namespace App\Services;

class ShowroomStructuredData
{
    private const DAY_NAMES = [
        'mon' => 'Monday',
        'monday' => 'Monday',
        'tue' => 'Tuesday',
        'tues' => 'Tuesday',
        'tuesday' => 'Tuesday',
        'wed' => 'Wednesday',
        'wednesday' => 'Wednesday',
        'thu' => 'Thursday',
        'thur' => 'Thursday',
        'thurs' => 'Thursday',
        'thursday' => 'Thursday',
        'fri' => 'Friday',
        'friday' => 'Friday',
        'sat' => 'Saturday',
        'saturday' => 'Saturday',
        'sun' => 'Sunday',
        'sunday' => 'Sunday',
    ];

    public static function build(object $showroom, string $url, ?string $imageUrl = null): array
    {
        $data = [
            '@type' => 'FurnitureStore',
            'name' => $showroom->name ?? 'Super Siesta Showroom',
            'url' => $url,
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => $showroom->address ?? '',
                'addressLocality' => $showroom->city ?? '',
                'addressCountry' => 'TN',
            ],
        ];

        $telephone = self::normalizeTelephone($showroom->phone ?? null);
        if ($telephone !== null) {
            $data['telephone'] = $telephone;
        }

        $email = trim((string) ($showroom->email ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            $data['email'] = $email;
        }

        if (!empty($showroom->lat) && !empty($showroom->lng)) {
            $data['geo'] = [
                '@type' => 'GeoCoordinates',
                'latitude' => (float) $showroom->lat,
                'longitude' => (float) $showroom->lng,
            ];
        }

        if (!empty($showroom->google_maps_url)) {
            $data['hasMap'] = $showroom->google_maps_url;
        }

        $openingHours = self::buildOpeningHours($showroom);
        if ($openingHours !== []) {
            $data['openingHoursSpecification'] = $openingHours;
        }

        if ($imageUrl !== null && $imageUrl !== '') {
            $data['image'] = $imageUrl;
        }

        return $data;
    }

    private static function buildOpeningHours(object $showroom): array
    {
        $openingDays = $showroom->opening_days ?? [];
        if (is_string($openingDays)) {
            $decoded = json_decode($openingDays, true);
            $openingDays = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($openingDays)) {
            return [];
        }

        $opens = self::normalizeTime($showroom->opening_hours_from ?? null);
        $closes = self::normalizeTime($showroom->opening_hours_until ?? null);
        if ($opens === null || $closes === null) {
            return [];
        }

        $days = [];
        foreach ($openingDays as $key => $enabled) {
            $isListEntry = is_int($key);
            if (!$isListEntry && !self::isEnabled($enabled)) {
                continue;
            }

            $day = $isListEntry ? $enabled : $key;
            if (!is_string($day)) {
                continue;
            }

            $schemaDay = self::DAY_NAMES[strtolower(trim($day))] ?? null;
            if ($schemaDay !== null) {
                $days[] = "https://schema.org/{$schemaDay}";
            }
        }

        $days = array_values(array_unique($days));
        if ($days === []) {
            return [];
        }

        return [[
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => $days,
            'opens' => $opens,
            'closes' => $closes,
        ]];
    }

    private static function normalizeTelephone(?string $telephone): ?string
    {
        $telephone = trim($telephone ?? '');
        if ($telephone === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $telephone);
        if ($digits === null) {
            return $telephone;
        }

        if (strlen($digits) === 8) {
            return '+216' . $digits;
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '216')) {
            return '+' . $digits;
        }

        if (strlen($digits) === 13 && str_starts_with($digits, '00216')) {
            return '+' . substr($digits, 2);
        }

        return $telephone;
    }

    private static function normalizeTime($time): ?string
    {
        if (!is_string($time) && !is_numeric($time)) {
            return null;
        }

        if (!preg_match('/^(\d{1,2}):([0-5]\d)$/', trim((string) $time), $matches)) {
            return null;
        }

        $hour = (int) $matches[1];
        if ($hour > 23) {
            return null;
        }

        return sprintf('%02d:%02d', $hour, (int) $matches[2]);
    }

    private static function isEnabled($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return $value === 1 || $value === 1.0;
        }

        return is_string($value)
            && in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
    }
}
