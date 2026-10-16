<?php

namespace Tests\Unit;

use App\Exceptions\EmiratesIdException;
use App\Support\EmiratesId;
use App\Support\IdentityRules;
use DateTimeImmutable;
use DateTimeZone;
use Tests\TestCase;

class EmiratesIdTest extends TestCase
{
    private const SAMPLE = 'C:/Users/webi_/Downloads/EID_AhmadQasim.pdf';

    public function test_machine_lines_fill_name_id_and_nationality(): void
    {
        $card = EmiratesId::fromMachineLines(
            'ILARE1540918136784199919159477',
            '9906138M2804165JOR<<<<<<<<<<<2',
            'ZOHDI<QASIM<<AHMAD<AKRAM<<<<<<',
        );

        $this->assertSame([
            'name' => 'Ahmad Akram Zohdi Qasim',
            'national_id' => '784-1999-1915947-7',
            'nationality' => 'الأردن',
            'expiry' => '2028-04-16',
        ], $card);
    }

    public function test_real_card_expiry_is_valid_on_its_own_day_and_rejected_after(): void
    {
        $card = $this->sample();
        $dubai = new DateTimeZone('Asia/Dubai');

        $this->assertSame('2028-04-16', $card['expiry']);
        $this->assertTrue(IdentityRules::isCurrentExpiry($card['expiry'], new DateTimeImmutable('2026-10-15 12:00:00', $dubai)));
        $this->assertTrue(IdentityRules::isCurrentExpiry($card['expiry'], new DateTimeImmutable('2028-04-16 23:30:00', $dubai)));
        $this->assertFalse(IdentityRules::isCurrentExpiry($card['expiry'], new DateTimeImmutable('2028-04-17 00:05:00', $dubai)));

        $accepted = EmiratesId::accept($card, new DateTimeImmutable('2028-04-16 09:00:00', $dubai));
        $this->assertSame($card['national_id'], $accepted['national_id']);

        $expired = $card;
        $expired['expiry'] = '2020-04-16';
        try {
            EmiratesId::accept($expired, new DateTimeImmutable('2026-10-15', $dubai));
            $this->fail('An expired identity was accepted.');
        } catch (EmiratesIdException $exception) {
            $this->assertStringContainsString('منتهية', $exception->getMessage());
        }
    }

    public function test_sample_pdf_is_read_without_creating_data(): void
    {
        $card = $this->sample();

        $this->assertSame('Ahmad Akram Zohdi Qasim', $card['name']);
        $this->assertSame('784-1999-1915947-7', $card['national_id']);
        $this->assertSame('الأردن', $card['nationality']);
        $this->assertSame('2028-04-16', $card['expiry']);
    }

    public function test_unreadable_file_is_rejected_in_arabic(): void
    {
        try {
            EmiratesId::read('not-an-identity');
            $this->fail('A garbage file was accepted.');
        } catch (EmiratesIdException $exception) {
            $this->assertStringContainsString('تعذّر قراءة', $exception->getMessage());
        }
    }

    /**
     * @return array{name: string, national_id: string, nationality: string, expiry: string}
     */
    private function sample(): array
    {
        if (! is_file(self::SAMPLE)) {
            $this->markTestSkipped('Emirates ID sample is not on this machine.');
        }

        return EmiratesId::read((string) file_get_contents(self::SAMPLE), new DateTimeImmutable('2026-10-15', new DateTimeZone('Asia/Dubai')));
    }
}
