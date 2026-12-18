<?php

declare(strict_types=1);

namespace App\Tests\Unit\Helper;

use App\Helper\FileSizeHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tailles lisibles des graphiques (formatFileSize() de BackupTask dans Laravel).
 */
final class FileSizeHelperTest extends TestCase
{
    /**
     * @return iterable<array{int, string}>
     */
    public static function sizes(): iterable
    {
        yield [500, '500 B'];
        yield [1024, '1 KB'];
        yield [1500, '1 KB'];
        yield [1048576, '1 MB'];
        yield [1500000, '1 MB'];
        yield [1073741824, '1 GB'];
        yield [1500000000, '1 GB'];
    }

    #[DataProvider('sizes')]
    public function testItFormatsASize(int $bytes, string $expected): void
    {
        self::assertSame($expected, FileSizeHelper::format($bytes));
    }
}
