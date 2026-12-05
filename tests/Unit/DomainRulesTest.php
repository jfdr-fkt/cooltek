<?php

namespace Tests\Unit;

use App\Enums\BookingStatus;
use App\Support\PhoneNumber;
use App\Support\ReferenceCode;
use PHPUnit\Framework\TestCase;

class DomainRulesTest extends TestCase
{
    public function test_phone_numbers_are_normalized(): void
    {
        $this->assertSame('09171234567', PhoneNumber::normalize('0917 123 4567'));
        $this->assertSame('09171234567', PhoneNumber::normalize('+63 917-123-4567'));
        $this->assertSame('09171234567', PhoneNumber::normalize('639171234567'));
        $this->assertFalse(PhoneNumber::isValid('12345'));
        $this->assertSame('0917 ••• 4567', PhoneNumber::mask('09171234567'));
    }

    public function test_reference_codes_use_unambiguous_characters(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $this->assertMatchesRegularExpression('/^CT-[2-9A-HJ-NP-Z]{6}$/', ReferenceCode::generate('CT', fn () => false));
        }

        $this->assertSame('CT-4F9K2Q', ReferenceCode::normalize(' ct 4f9k2q '));
    }

    public function test_status_transitions_follow_the_workflow(): void
    {
        $this->assertTrue(BookingStatus::Pending->canTransitionTo(BookingStatus::Confirmed));
        $this->assertTrue(BookingStatus::Scheduled->canTransitionTo(BookingStatus::InProgress));
        $this->assertTrue(BookingStatus::InProgress->canTransitionTo(BookingStatus::Completed));

        $this->assertFalse(BookingStatus::Pending->canTransitionTo(BookingStatus::Completed));
        $this->assertFalse(BookingStatus::Completed->canTransitionTo(BookingStatus::Cancelled));
        $this->assertFalse(BookingStatus::Cancelled->canTransitionTo(BookingStatus::Confirmed));
        $this->assertFalse(BookingStatus::InProgress->customerCanCancel());
        $this->assertTrue(BookingStatus::Pending->customerCanCancel());
    }
}
