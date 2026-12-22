<?php

namespace Tests\Feature;

use App\Models\Booking;
use Tests\TestCase;

class BookingDateTest extends TestCase
{
    public function test_booking_date_is_serialized_as_a_calendar_date(): void
    {
        $booking = new Booking(['booking_date' => '2026-12-22']);

        $this->assertSame('2026-12-22', $booking->toArray()['booking_date']);
        $this->assertSame('2026-12-22', $booking->booking_date->toDateString());
    }
}
