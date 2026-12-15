<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class VenuePerformanceTest extends TestCase
{
    use RefreshDatabase;

    /** venue name => confirmed bookings in December 2026 */
    private const COUNTS = ['V16' => 16, 'V15' => 15, 'V10a' => 10, 'V10b' => 10, 'V9' => 9, 'V5' => 5, 'V4' => 4, 'V0' => 0];

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create());

        foreach (self::COUNTS as $name => $count) {
            $this->seedBookings(Venue::factory()->create(['name' => $name]), $count);
        }

        // Noise that must not affect December: cancelled bookings and another month.
        $v4 = Venue::where('name', 'V4')->first();
        $this->seedBookings($v4, 20, status: BookingStatus::Cancelled);
        $this->seedBookings($v4, 20, month: 11);
    }

    private function rows(string $query = '?month=12&year=2026'): array
    {
        return collect($this->getJson('/api/reports/venues/performance'.$query)->assertOk()->json('data'))
            ->keyBy('venue_name')
            ->all();
    }

    #[Test]
    public function it_returns_the_required_fields(): void
    {
        $this->getJson('/api/reports/venues/performance?month=12&year=2026')
            ->assertOk()
            ->assertJsonStructure(['success', 'data' => [['venue_id', 'venue_name', 'booking_count', 'category', 'rank']], 'meta', 'links'])
            ->assertJsonPath('period', ['month' => 12, 'year' => 2026])
            ->assertJsonPath('ranking', 'dense');
    }

    #[Test]
    public function it_assigns_categories_on_boundaries(): void
    {
        $categories = array_map(fn ($row) => $row['category'], $this->rows());

        $this->assertSame(
            ['V16' => 'A', 'V15' => 'B', 'V10a' => 'B', 'V10b' => 'B', 'V9' => 'C', 'V5' => 'C', 'V4' => 'D', 'V0' => 'D'],
            $categories,
        );
    }

    #[Test]
    public function it_counts_only_confirmed_bookings_of_the_month(): void
    {
        $this->assertSame(4, $this->rows()['V4']['booking_count']);
    }

    #[Test]
    public function it_uses_dense_rank_for_ties(): void
    {
        $ranks = array_map(fn ($row) => $row['rank'], $this->rows());

        $this->assertSame(['V16' => 1, 'V15' => 2, 'V10a' => 3, 'V10b' => 3, 'V9' => 4, 'V5' => 5, 'V4' => 6, 'V0' => 7], $ranks);
    }

    #[Test]
    public function it_paginates(): void
    {
        $this->getJson('/api/reports/venues/performance?month=12&year=2026&per_page=3&page=2')
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.venue_name', 'V10b')
            ->assertJsonPath('meta.total', 8);
    }

    #[Test]
    public function it_validates_input(): void
    {
        $this->getJson('/api/reports/venues/performance?month=12')->assertStatus(422)->assertJsonValidationErrors('year');
        $this->getJson('/api/reports/venues/performance?month=13&year=1900')->assertStatus(422)->assertJsonValidationErrors(['month', 'year']);
    }
}
