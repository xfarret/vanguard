<?php

declare(strict_types=1);

namespace App\Helper;

final class FileSizeHelper
{
    private const array UNITS = ['B', 'KB', 'MB', 'GB', 'TB', 'PB', 'EB', 'ZB', 'YB'];

    /**
     * Number::fileSize() de Laravel : unités de 1024, sans décimale.
     */
    public static function format(int $bytes): string
    {
        $unit = 0;
        $value = (float) $bytes;
        while (abs($value) / 1024 > 0.9 && $unit < \count(self::UNITS) - 1) {
            $value /= 1024;
            ++$unit;
        }

        return \sprintf('%s %s', number_format($value), self::UNITS[$unit]);
    }
}
