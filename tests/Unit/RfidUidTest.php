<?php

namespace Tests\Unit;

use App\Services\RfidUid;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RfidUidTest extends TestCase
{
    #[DataProvider('uidFormats')]
    public function test_it_normalizes_only_complete_hexadecimal_byte_sequences(string $input, ?string $expected): void
    {
        $this->assertSame($expected, (new RfidUid)->normalize($input));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function uidFormats(): iterable
    {
        yield 'plain lowercase' => ['00ab1234', '00AB1234'];
        yield 'colon-delimited' => ['00:aB:12:34', '00AB1234'];
        yield 'space-delimited' => [' 00 aB  12 34 ', '00AB1234'];
        yield 'seven bytes' => ['00:01:02:03:04:05:ab', '000102030405AB'];
        yield 'ten bytes' => ['00 01 02 03 04 05 06 07 08 ab', '000102030405060708AB'];
        yield 'unsupported length' => ['0102030405', null];
        yield 'odd group' => ['0:AB:123:4', null];
        yield 'unsupported letters' => ['00:AQ:12:34', null];
        yield 'mixed delimiters' => ['00:AB 12:34', null];
        yield 'extra separator' => ['00::AB:12:34', null];
        yield 'hyphens' => ['00-AB-12-34', null];
        yield 'empty' => ['', null];
        yield 'line break' => ["00 AB\n12 34", null];
    }
}
