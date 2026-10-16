<?php

namespace Tests\Unit;

use App\Exceptions\ContractUnreadableException;
use App\Services\SharjahContractParser;
use PHPUnit\Framework\TestCase;

class SharjahContractParserTest extends TestCase
{
    public function test_it_reads_the_sharjah_contract(): void
    {
        $parsed = (new SharjahContractParser)->parseText(file_get_contents(__DIR__.'/../Fixtures/sharjah-contract.txt'));

        $this->assertSame('202600006800386', $parsed['contract_number']);
        $this->assertSame('2026-03-25', $parsed['start_date']);
        $this->assertSame('2027-03-24', $parsed['end_date']);
        $this->assertSame('30000.00', $parsed['annual_rent']);
        $this->assertSame('27500.00', $parsed['total_rent']);
        $this->assertSame('2500.00', $parsed['monthly_rent']);
        $this->assertSame(25, $parsed['due_day']);
        $this->assertSame('Dinesh Roopchand Jaiswal', $parsed['tenant']['name']);
        $this->assertSame('784198921709907', $parsed['tenant']['national_id']);
        $this->assertSame('0501788719', $parsed['tenant']['phone']);
        $this->assertSame('dinesh@gmail.com', $parsed['tenant']['email']);
        $this->assertSame('Yaaqoub Ahmed Hasan Ghareeb Alhosani', $parsed['lessor']['name']);
        $this->assertSame('sharjah', $parsed['property']['emirate']);
        $this->assertSame('خورفكان', $parsed['property']['city']);
        $this->assertSame('الخالدية', $parsed['property']['suburb']);
        $this->assertSame('حي الشرق', $parsed['property']['area']);
        $this->assertSame('463', $parsed['property']['government_no']);
        $this->assertSame('102', $parsed['unit']['number']);
        $this->assertSame('Apartment', $parsed['unit']['type']);
        $this->assertSame(30, $parsed['grace_days']);
        $this->assertTrue($parsed['multiple_rent']);
    }

    public function test_it_rejects_a_file_that_is_not_a_contract(): void
    {
        $this->expectException(ContractUnreadableException::class);

        (new SharjahContractParser)->parseText('this is a receipt, not a lease');
    }
}
