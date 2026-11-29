<?php

namespace App\Libraries;

final class DateRange
{
    public const END_RULES = ['permit_empty', 'valid_date[Y-m-d]', [self::class, 'validateEnd']];

    public static function validateEnd($end, array $data, ?string &$error = null): bool
    {
        $start = $data['Inicia'] ?? null;
        if (!is_string($end) || !is_string($start) || $end < $start) {
            $error = 'La fecha final no puede ser anterior a la fecha inicial.';

            return false;
        }

        return true;
    }
}
