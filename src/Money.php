<?php
declare(strict_types=1);

namespace MiniLedger;

/**
 * Money is stored and moved as integer minor units (piastres / cents).
 *
 * Integers avoid the rounding errors of floating point: 0.1 + 0.2 must never
 * become 0.30000000000000004 in a ledger. Formatting to "1,250.75 EGP" only
 * happens when a value is displayed.
 */
final class Money
{
    public const SCALE = 100;

    /**
     * Parses user input such as "1,250.75" into minor units. Returns null when invalid.
     */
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

    /**
     * Formats minor units for display, e.g. 125075 => "1,250.75 EGP".
     */
    public static function format(int $minor, string $currency = 'EGP'): string
    {
        $sign   = $minor < 0 ? '-' : '';
        $minor  = abs($minor);
        $whole  = number_format(intdiv($minor, self::SCALE), 0, '.', ',');
        $cents  = str_pad((string) ($minor % self::SCALE), 2, '0', STR_PAD_LEFT);

        return sprintf('%s%s.%s %s', $sign, $whole, $cents, $currency);
    }

    /**
     * Formats minor units without the currency code, for table cells.
     */
    public static function amount(int $minor): string
    {
        $sign  = $minor < 0 ? '-' : '';
        $minor = abs($minor);
        $whole = number_format(intdiv($minor, self::SCALE), 0, '.', ',');
        $cents = str_pad((string) ($minor % self::SCALE), 2, '0', STR_PAD_LEFT);

        return $sign . $whole . '.' . $cents;
    }
}
