<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class VenueReportTest extends TestCase
{
    use RefreshDatabase;

    private Venue $alpha;

    private Venue $bravo;

    private Venue $charlie;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create());

        $this->alpha = Venue::factory()->create(['name' => 'Alpha']);
        $this->bravo = Venue::factory()->create(['name' => 'Bravo']);
        $this->charlie = Venue::factory()->create(['name' => 'Charlie']); // no bookings

        $this->seedBookings($this->alpha, 6);                                   // Dec 2026
        $this->seedBookings($this->alpha, 4, status: BookingStatus::Cancelled); // must be ignored
        $this->seedBookings($this->bravo, 3);                                   // Dec 2026
        $this->seedBookings($this->bravo, 5, month: 11);                        // Nov 2026
    }

    #[Test]
    public function it_lists_venues_with_confirmed_booking_counts_only(): void
    {
        $this->getJson('/api/reports/venues')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.name', 'Bravo')            // 8 all-time
            ->assertJsonPath('data.0.booking_count', 8)
            ->assertJsonPath('data.1.name', 'Alpha')            // 6 (cancelled ignored)
            ->assertJsonPath('data.1.booking_count', 6)
            ->assertJsonPath('data.2.booking_count', 0)         // zero-booking venues included
            ->assertJsonStructure([
                'success', 'message',
                'data' => [['id', 'name', 'city', 'open_time', 'close_time', 'timezone', 'is_active', 'booking_count']],
                'links', 'meta' => ['current_page', 'per_page', 'total', 'last_page'],
                'filters', 'highest_count_venues', 'lowest_count_venues',
            ]);
    }

    #[Test]
    public function it_filters_by_month_and_year(): void
    {
        $this->getJson('/api/reports/venues?month=12&year=2026')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Alpha')
            ->assertJsonPath('data.0.booking_count', 6)
            ->assertJsonPath('data.1.name', 'Bravo')
            ->assertJsonPath('data.1.booking_count', 3);

        $this->getJson('/api/reports/venues?month=11&year=2026&venue_id='.$this->bravo->public_id)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.booking_count', 5);

        $this->getJson('/api/reports/venues?year=2026&venue_id='.$this->bravo->public_id)
            ->assertJsonPath('data.0.booking_count', 8);
    }

    #[Test]
    public function it_filters_by_min_and_max_count(): void
    {
        $this->getJson('/api/reports/venues?month=12&year=2026&min_count=1&max_count=5')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Bravo');

        $this->getJson('/api/reports/venues?month=12&year=2026&max_count=0')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Charlie');
    }

    #[Test]
    public function it_paginates_and_sorts(): void
    {
        $this->getJson('/api/reports/venues?page=2&per_page=2&sort_by=name&sort_dir=asc')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Charlie')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3);
    }

    #[Test]
    public function it_returns_top_and_bottom_n_over_the_whole_filtered_set(): void
    {
        $this->getJson('/api/reports/venues?month=12&year=2026&per_page=1&top_n=2')
            ->assertJsonCount(1, 'data')
            ->assertJsonCount(2, 'highest_count_venues')
            ->assertJsonPath('highest_count_venues.0.name', 'Alpha')
            ->assertJsonPath('highest_count_venues.1.name', 'Bravo')
            ->assertJsonCount(2, 'lowest_count_venues')
            ->assertJsonPath('lowest_count_venues.0.name', 'Charlie')
            ->assertJsonPath('lowest_count_venues.1.name', 'Bravo');
    }

    #[Test]
    public function it_validates_filters(): void
    {
        $this->getJson('/api/reports/venues?month=13')->assertStatus(422)->assertJsonValidationErrors(['month', 'year']);
        $this->getJson('/api/reports/venues?min_count=5&max_count=2')->assertStatus(422)->assertJsonValidationErrors('max_count');
        $this->getJson('/api/reports/venues?per_page=500&sort_by=foo')->assertStatus(422)->assertJsonValidationErrors(['per_page', 'sort_by']);
        $this->getJson('/api/reports/venues?venue_id=9999')->assertStatus(422)->assertJsonValidationErrors('venue_id');
    }

    #[Test]
    public function reports_require_authentication(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/reports/venues')->assertUnauthorized()->assertJsonPath('error_code', 'UNAUTHENTICATED');
        $this->getJson('/api/reports/venues/performance')->assertUnauthorized();
    }
}
