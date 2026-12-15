<?php

namespace Tests\Feature;

use App\Models\Court;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CourtListTest extends TestCase
{
    use RefreshDatabase;

    private Venue $open;

    private Venue $closed;

    protected function setUp(): void
    {
        parent::setUp();

        $this->open = Venue::factory()->create(['name' => 'Open Arena']);
        Court::create(['venue_id' => $this->open->id, 'name' => 'Court 1']);
        Court::create(['venue_id' => $this->open->id, 'name' => 'Court 2']);
        Court::create(['venue_id' => $this->open->id, 'name' => 'Court 3', 'is_active' => false]);

        $this->closed = Venue::factory()->create(['name' => 'Closed Hall', 'is_active' => false]);
        Court::create(['venue_id' => $this->closed->id, 'name' => 'Court 1']);

        Sanctum::actingAs(User::factory()->create());
    }

    #[Test]
    public function it_lists_courts_with_their_venue(): void
    {
        $this->getJson('/api/courts')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(4, 'data')
            ->assertJsonStructure(['data' => [['id', 'name', 'is_active', 'bookable', 'venue' => ['id', 'name', 'open_time', 'close_time', 'timezone', 'is_active']]], 'links', 'meta'])
            ->assertJsonPath('data.0.venue.name', 'Closed Hall')
            ->assertJsonPath('data.1.venue.name', 'Open Arena')
            ->assertJsonPath('data.1.name', 'Court 1');
    }

    #[Test]
    public function bookable_means_court_and_venue_are_both_active(): void
    {
        $this->getJson('/api/courts?bookable=true')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.bookable', true)
            ->assertJsonPath('data.1.bookable', true);

        $notBookable = $this->getJson('/api/courts?bookable=0')->assertOk()->assertJsonCount(2, 'data')->json('data');
        $this->assertEqualsCanonicalizing(['Closed Hall / Court 1', 'Open Arena / Court 3'], array_map(fn ($c) => "{$c['venue']['name']} / {$c['name']}", $notBookable));
        $this->assertFalse(collect($notBookable)->contains('bookable', true));
    }

    #[Test]
    public function it_filters_by_venue_and_paginates(): void
    {
        $this->getJson('/api/courts?venue_id='.$this->open->public_id)
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.venue.id', $this->open->public_id);

        $this->getJson('/api/courts?per_page=1&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('meta.current_page', 2);
    }

    #[Test]
    public function it_validates_filters_and_requires_a_token(): void
    {
        $this->getJson('/api/courts?venue_id=nope&bookable=maybe&per_page=500')
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors(['venue_id', 'bookable', 'per_page']);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/courts')->assertStatus(401)->assertJsonPath('error_code', 'UNAUTHENTICATED');
    }
}
