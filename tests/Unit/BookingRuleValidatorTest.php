<?php

namespace Tests\Unit;

use App\DTOs\Booking\CreateBookingData;
use App\Exceptions\Booking\BookingRuleViolationException;
use App\Models\Venue;
use App\Services\Booking\BookingRuleValidator;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class BookingRuleValidatorTest extends TestCase
{
    private BookingRuleValidator $validator;

    private Venue $venue;

    private CarbonImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->validator = new BookingRuleValidator;
        $this->venue = new Venue(['open_time' => '06:00:00', 'close_time' => '22:00:00', 'timezone' => 'Asia/Kolkata']);
        $this->now = CarbonImmutable::parse('2026-12-14 10:00:00', 'Asia/Kolkata');
    }

    private function data(string $date, string $start, string $end): CreateBookingData
    {
        return CreateBookingData::fromRequest(1, ['court_id' => 1, 'booking_date' => $date, 'start_time' => $start, 'end_time' => $end]);
    }

    private function errorsFor(CreateBookingData $data): array
    {
        try {
            $this->validator->validate($this->venue, $data, $this->now);
        } catch (BookingRuleViolationException $e) {
            return $e->errors;
        }

        return [];
    }

    #[Test]
    public function a_valid_slot_passes(): void
    {
        $this->assertSame([], $this->errorsFor($this->data('2026-12-15', '10:00', '11:30')));
    }

    #[Test]
    public function it_collects_all_violations_at_once(): void
    {
        $errors = $this->errorsFor($this->data('2027-02-01', '05:00', '05:15'));

        $this->assertArrayHasKey('end_time', $errors);      // duration
        $this->assertArrayHasKey('start_time', $errors);    // working hours
        $this->assertArrayHasKey('booking_date', $errors);  // > 30 days
    }

    #[Test]
    public function duration_limits_are_inclusive(): void
    {
        $this->assertSame([], $this->errorsFor($this->data('2026-12-15', '10:00', '10:30')));
        $this->assertSame([], $this->errorsFor($this->data('2026-12-15', '10:00', '12:00')));
        $this->assertArrayHasKey('end_time', $this->errorsFor($this->data('2026-12-15', '10:00', '12:30')));
    }

    #[Test]
    public function default_timezone_is_asia_kolkata(): void
    {
        $this->assertSame('Asia/Kolkata', (new Venue)->timezone);
    }
}
