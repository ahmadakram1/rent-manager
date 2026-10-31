<?php

namespace Tests\Unit;

use App\Support\LatinDigits;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LatinDigitsTest extends TestCase
{
    #[Test]
    public function arabic_and_persian_digits_become_english(): void
    {
        $this->assertSame('0501234567', LatinDigits::latin('٠٥٠١٢٣٤٥٦٧'));
        $this->assertSame('24000.50', LatinDigits::latin('۲۴۰۰۰٫۵۰'));
        $this->assertSame('شقة 502', LatinDigits::latin('شقة ٥٠٢'));
        $this->assertSame('1,234.5', LatinDigits::latin('١٬٢٣٤٫٥'));
    }
}
