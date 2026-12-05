<?php

namespace App\Support;

use App\Domain\Billing\Models\Setting;

final class ClinicPhones
{
    /**
     * @return list<array{id:string,label:string,number:string,kind:string,tel:string,wa:?string}>
     */
    public static function list(): array
    {
        $raw = Setting::getValue('clinic.phones');
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && $decoded !== []) {
                return self::normalizeList($decoded);
            }
        }

        $entries = [
            [
                'id' => 'main',
                'label' => 'پشتیبانی کلینیک',
                'number' => (string) Setting::getValue('clinic.phone', config('services.clinic.phone')),
                'kind' => 'landline',
            ],
            [
                'id' => 'mobile',
                'label' => 'موبایل پذیرش',
                'number' => (string) Setting::getValue('clinic.phone_mobile', ''),
                'kind' => 'mobile',
            ],
            [
                'id' => 'whatsapp',
                'label' => 'واتساپ',
                'number' => (string) Setting::getValue('clinic.whatsapp', ''),
                'kind' => 'whatsapp',
            ],
        ];

        return self::normalizeList($entries);
    }

    /**
     * @param  list<array<string,mixed>>  $entries
     * @return list<array{id:string,label:string,number:string,kind:string,tel:string,wa:?string}>
     */
    private static function normalizeList(array $entries): array
    {
        $out = [];
        foreach ($entries as $i => $row) {
            if (! is_array($row)) {
                continue;
            }
            $number = self::displayNumber((string) ($row['number'] ?? $row['phone'] ?? ''));
            $digits = self::digitsOnly($number);
            if ($digits === '') {
                continue;
            }
            $kind = (string) ($row['kind'] ?? 'phone');
            $id = (string) ($row['id'] ?? $kind.'-'.$i);
            $label = trim((string) ($row['label'] ?? 'تماس')) ?: 'تماس';
            $tel = self::telHref($digits);
            $wa = $kind === 'whatsapp' ? self::whatsappHref($digits) : null;
            $out[] = [
                'id' => $id,
                'label' => $label,
                'number' => $number !== '' ? $number : $digits,
                'kind' => $kind,
                'tel' => $tel,
                'wa' => $wa,
            ];
        }

        return $out;
    }

    public static function displayNumber(string $raw): string
    {
        $clean = trim($raw);
        if ($clean === '') {
            return '';
        }

        return preg_replace('/\s+/', ' ', $clean) ?? $clean;
    }

    public static function digitsOnly(string $raw): string
    {
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $arabic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $latin = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $clean = str_replace($persian, $latin, $raw);
        $clean = str_replace($arabic, $latin, $clean);

        return preg_replace('/\D+/', '', $clean) ?? '';
    }

    public static function telHref(string $digits): string
    {
        if (str_starts_with($digits, '98') && strlen($digits) >= 12) {
            return '+'.$digits;
        }
        if (str_starts_with($digits, '0')) {
            return '+98'.substr($digits, 1);
        }

        return $digits;
    }

    public static function whatsappHref(string $digits): string
    {
        $intl = $digits;
        if (str_starts_with($intl, '0')) {
            $intl = '98'.substr($intl, 1);
        } elseif (! str_starts_with($intl, '98')) {
            $intl = '98'.$intl;
        }

        return 'https://wa.me/'.$intl;
    }
}
