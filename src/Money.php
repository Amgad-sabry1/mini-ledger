<?php
declare(strict_types=1);

namespace MiniLedger;

/**
 * Money as integer minor units (piastres / cents).
 */
final class Money
{
    public const SCALE = 100;

    public static function parse(string $input): ?int
    {
        $value = str_replace([',', ' ', "\u{00A0}"], '', trim($input));

        if ($value === '' || preg_match('/^\d{1,15}(\.\d{1,2})?$/', $value) !== 1) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = str_pad($fraction, 2, '0');

        return ((int) $whole) * self::SCALE + (int) $fraction;
    }

    public static function format(int $minor, string $currency = 'EGP'): string
    {
        $sign   = $minor < 0 ? '-' : '';
        $minor  = abs($minor);
        $whole  = number_format(intdiv($minor, self::SCALE), 0, '.', ',');
        $cents  = str_pad((string) ($minor % self::SCALE), 2, '0', STR_PAD_LEFT);

        return sprintf('%s%s.%s %s', $sign, $whole, $cents, $currency);
    }

    public static function amount(int $minor): string
    {
        $sign  = $minor < 0 ? '-' : '';
        $minor = abs($minor);
        $whole = number_format(intdiv($minor, self::SCALE), 0, '.', ',');
        $cents = str_pad((string) ($minor % self::SCALE), 2, '0', STR_PAD_LEFT);

        return $sign . $whole . '.' . $cents;
    }
}
