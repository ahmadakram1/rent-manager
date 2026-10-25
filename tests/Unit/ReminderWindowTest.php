<?php

namespace Tests\Unit;

use App\Support\PhoneNumber;
use App\Support\ReminderWindow;
use PHPUnit\Framework\TestCase;

class ReminderWindowTest extends TestCase
{
    public function test_statuses_follow_the_contract_end_date(): void
    {
        $this->assertSame('completed', ReminderWindow::status('2026-10-01', '2026-10-24', true, true));
        $this->assertSame('missing', ReminderWindow::status('2026-12-01', '2026-10-24', false, true));
        $this->assertSame('overdue', ReminderWindow::status('2026-10-01', '2026-10-24', false, false));
        $this->assertSame('due_today', ReminderWindow::status('2026-10-24', '2026-10-24', false, false));
        $this->assertSame('upcoming', ReminderWindow::status('2026-11-01', '2026-10-24', false, false));
        $this->assertSame(-23, ReminderWindow::daysRemaining('2026-10-01', '2026-10-24'));
        $this->assertSame(0, ReminderWindow::daysRemaining('2026-10-24', '2026-10-24'));
    }

    public function test_uae_numbers_become_international_digits(): void
    {
        $this->assertSame('971501234567', PhoneNumber::whatsapp('0501234567'));
        $this->assertSame('+971501234567', PhoneNumber::e164('+971 50 123 4567'));
        $this->assertSame('+971501234567', PhoneNumber::e164('00971501234567'));
        $this->assertNull(PhoneNumber::digits('123'));
        $message = ReminderWindow::message('أحمد', '100', '2026-12-01', 8);
        $this->assertStringContainsString('أحمد', $message);
        $this->assertStringContainsString('Reminder: أحمد contract No. 100 ends in 8 days on 2026-12-01.', $message);
        $this->assertLessThan(strpos($message, 'Reminder:'), strpos($message, 'تذكير:'));
    }
}
