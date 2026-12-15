<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_shows_ranking_top_bottom_and_the_day_bookings(): void
    {
        $court = $this->makeCourt(['name' => 'Smash Arena']);
        $this->seedBookings($court->venue, 3);
        Venue::factory()->create(['name' => 'Quiet Hall']);
        $this->bookFor($court, '2026-12-20', '18:00:00', '19:30:00', user: User::factory()->create(['name' => 'Asha']));

        $this->get('/dashboard?month=2026-12&date=2026-12-20')
            ->assertOk()
            ->assertSeeInOrder(['Venue ranking — December 2026', 'Smash Arena', 'Quiet Hall'])
            ->assertSee('Most booked venues')
            ->assertSee('Least booked venues')
            ->assertSeeInOrder(['Bookings on Sun, 20 Dec 2026', '18:00 – 19:30', 'Smash Arena', 'Asha']);
    }

    #[Test]
    public function it_shows_an_empty_state_and_validates_input(): void
    {
        $this->get('/dashboard?date=2026-12-25')->assertOk()->assertSee('No bookings on this day.');
        $this->get('/dashboard?month=12-2026')->assertSessionHasErrors('month');
    }
}
