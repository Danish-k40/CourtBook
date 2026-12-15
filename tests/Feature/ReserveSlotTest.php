<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Court;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReserveSlotTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Court $court;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->court = $this->makeCourt();
        Sanctum::actingAs($this->user);
    }

    private function reserve(array $overrides = [])
    {
        return $this->postJson('/api/bookings', array_merge([
            'court_id' => $this->court->public_id,
            'booking_date' => '2026-12-20',
            'start_time' => '10:00',
            'end_time' => '11:00',
        ], $overrides));
    }

    #[Test]
    public function it_reserves_an_available_slot(): void
    {
        $this->reserve()
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.booking_date', '2026-12-20')
            ->assertJsonPath('data.start_time', '10:00')
            ->assertJsonPath('data.end_time', '11:00')
            ->assertJsonPath('data.duration_minutes', 60)
            ->assertJsonPath('data.court.id', $this->court->public_id);

        $this->assertDatabaseHas('bookings', [
            'court_id' => $this->court->id,
            'user_id' => $this->user->id,
            'booking_date' => '2026-12-20',
            'start_time' => '10:00:00',
            'status' => 'confirmed',
        ]);
    }

    #[Test]
    #[DataProvider('overlappingSlots')]
    public function it_rejects_overlapping_bookings_on_the_same_court(string $start, string $end): void
    {
        $this->bookFor($this->court, '2026-12-20', '10:00:00', '11:00:00');

        $this->reserve(['start_time' => $start, 'end_time' => $end])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'SLOT_UNAVAILABLE');

        $this->assertDatabaseCount('bookings', 1);
    }

    public static function overlappingSlots(): array
    {
        return [
            'identical' => ['10:00', '11:00'],
            'starts inside' => ['10:30', '11:30'],
            'ends inside' => ['09:30', '10:30'],
            'contains existing' => ['09:30', '11:30'],
            'inside existing' => ['10:15', '10:45'],
        ];
    }

    #[Test]
    public function back_to_back_slots_do_not_overlap(): void
    {
        $this->bookFor($this->court, '2026-12-20', '10:00:00', '11:00:00');

        $this->reserve(['start_time' => '11:00', 'end_time' => '12:00'])->assertCreated();
        $this->reserve(['start_time' => '09:00', 'end_time' => '10:00'])->assertCreated();
    }

    #[Test]
    public function same_slot_on_a_different_court_is_allowed(): void
    {
        $this->bookFor($this->court, '2026-12-20', '10:00:00', '11:00:00');
        $other = Court::factory()->for($this->court->venue)->create();

        $this->reserve(['court_id' => $other->public_id])->assertCreated();
    }

    #[Test]
    public function cancelled_bookings_do_not_block_the_slot(): void
    {
        $this->bookFor($this->court, '2026-12-20', '10:00:00', '11:00:00', BookingStatus::Cancelled);

        $this->reserve()->assertCreated();
    }

    #[Test]
    #[DataProvider('outsideWorkingHours')]
    public function it_rejects_bookings_outside_working_hours(string $start, string $end): void
    {
        $this->reserve(['start_time' => $start, 'end_time' => $end])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'BOOKING_RULE_VIOLATION')
            ->assertJsonValidationErrors('start_time');
    }

    public static function outsideWorkingHours(): array
    {
        return [
            'starts before opening' => ['05:30', '06:30'],
            'ends after closing' => ['21:30', '22:30'],
        ];
    }

    #[Test]
    public function slots_touching_opening_and_closing_times_are_allowed(): void
    {
        $this->reserve(['start_time' => '06:00', 'end_time' => '07:00'])->assertCreated();
        $this->reserve(['start_time' => '21:00', 'end_time' => '22:00'])->assertCreated();
    }

    #[Test]
    public function it_enforces_minimum_and_maximum_duration(): void
    {
        $this->reserve(['start_time' => '10:00', 'end_time' => '10:29'])
            ->assertStatus(422)->assertJsonValidationErrors('end_time');

        $this->reserve(['start_time' => '10:00', 'end_time' => '12:01'])
            ->assertStatus(422)->assertJsonValidationErrors('end_time');

        $this->reserve(['start_time' => '10:00', 'end_time' => '10:30'])->assertCreated();   // exactly 30 min
        $this->reserve(['start_time' => '12:00', 'end_time' => '14:00'])->assertCreated();   // exactly 2 h
    }

    #[Test]
    public function it_allows_booking_up_to_30_days_in_advance_only(): void
    {
        // now = 2026-12-14 → last bookable date = 2027-01-13
        $this->reserve(['booking_date' => '2027-01-13'])->assertCreated();

        $this->reserve(['booking_date' => '2027-01-14'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('booking_date');
    }

    #[Test]
    public function it_rejects_slots_in_the_past(): void
    {
        $this->reserve(['booking_date' => '2026-12-13'])->assertStatus(422)->assertJsonValidationErrors('booking_date');
        // today but already started (now = 10:00 IST)
        $this->reserve(['booking_date' => '2026-12-14', 'start_time' => '09:30', 'end_time' => '10:30'])
            ->assertStatus(422)->assertJsonValidationErrors('booking_date');
        // later today is fine
        $this->reserve(['booking_date' => '2026-12-14', 'start_time' => '11:00', 'end_time' => '12:00'])->assertCreated();
    }

    #[Test]
    public function it_validates_the_request_payload(): void
    {
        $this->postJson('/api/bookings', [
            'court_id' => 999,
            'booking_date' => '20-12-2026',
            'start_time' => '10am',
            'end_time' => '09:00',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors(['court_id', 'booking_date', 'start_time']);

        $this->postJson('/api/bookings', [])->assertStatus(422)
            ->assertJsonValidationErrors(['court_id', 'booking_date', 'start_time', 'end_time']);

        $this->reserve(['start_time' => '11:00', 'end_time' => '10:00'])
            ->assertStatus(422)->assertJsonValidationErrors('end_time');
    }

    #[Test]
    public function it_forbids_booking_at_an_inactive_venue_or_court(): void
    {
        $this->court->venue->update(['is_active' => false]);
        $this->reserve()->assertForbidden()->assertJsonPath('error_code', 'FORBIDDEN');

        $court = $this->makeCourt(courtAttributes: ['is_active' => false]);
        $this->reserve(['court_id' => $court->public_id])->assertForbidden();
    }

    #[Test]
    public function it_requires_authentication(): void
    {
        $this->app['auth']->forgetGuards();

        $this->withHeaders(['Authorization' => ''])
            ->postJson('/api/bookings', [])
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'UNAUTHENTICATED');
    }

    #[Test]
    public function it_respects_the_venue_timezone(): void
    {
        // Venue in New York: now (2026-12-14 10:00 IST) = 2026-12-13 23:30 EST,
        // so "2026-12-13 23:00" is in the past there, while 2027-01-12 is the last bookable date.
        $court = $this->makeCourt(['timezone' => 'America/New_York', 'open_time' => '00:00:00', 'close_time' => '23:59:00']);

        $this->reserve(['court_id' => $court->public_id, 'booking_date' => '2026-12-13', 'start_time' => '23:00', 'end_time' => '23:45'])
            ->assertStatus(422)->assertJsonValidationErrors('booking_date');

        $this->reserve(['court_id' => $court->public_id, 'booking_date' => '2027-01-13'])
            ->assertStatus(422)->assertJsonValidationErrors('booking_date');

        $this->reserve(['court_id' => $court->public_id, 'booking_date' => '2027-01-12'])->assertCreated();
    }

    #[Test]
    public function it_returns_a_request_id_header_for_tracing(): void
    {
        $this->reserve()->assertHeader('X-Request-Id')->assertHeader('X-Response-Time');
        $this->reserve(['start_time' => '15:00', 'end_time' => '16:00'])
            ->assertHeader('X-Request-Id');
    }
}
