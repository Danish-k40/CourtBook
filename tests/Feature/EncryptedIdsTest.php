<?php

namespace Tests\Feature;

use App\Models\Court;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** No API response exposes a database id, and no endpoint accepts one. */
class EncryptedIdsTest extends TestCase
{
    use RefreshDatabase;

    private Court $court;

    protected function setUp(): void
    {
        parent::setUp();
        $this->court = $this->makeCourt();
        $this->seedBookings($this->court->venue, 2);
        Sanctum::actingAs(User::factory()->create());
    }

    /** Every `id` / `*_id` value in the JSON body must be a 22-character encrypted string. */
    private function assertOnlyEncryptedIds(TestResponse $response): void
    {
        $ids = array_filter(Arr::dot($response->json()), fn ($value, $key) => preg_match('/(^|\.)(\w+_)?id$/', $key) && $value !== null, ARRAY_FILTER_USE_BOTH);

        $this->assertNotEmpty($ids);
        foreach ($ids as $key => $value) {
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22}$/', (string) $value, "{$key} is not encrypted");
        }
    }

    private function book(mixed $courtId, string $start = '10:00', string $end = '11:00'): TestResponse
    {
        return $this->postJson('/api/bookings', ['court_id' => $courtId, 'booking_date' => '2026-12-20', 'start_time' => $start, 'end_time' => $end]);
    }

    #[Test]
    public function every_endpoint_returns_only_encrypted_ids(): void
    {
        $this->assertOnlyEncryptedIds($this->book($this->court->public_id)->assertCreated());
        $this->assertOnlyEncryptedIds($this->getJson('/api/courts')->assertOk());
        $this->assertOnlyEncryptedIds($this->getJson('/api/reports/venues?month=12&year=2026&venue_id='.$this->court->venue->public_id)->assertOk());
        $this->assertOnlyEncryptedIds($this->getJson('/api/reports/venues/performance?month=12&year=2026')->assertOk());
    }

    #[Test]
    public function the_response_id_can_be_sent_back(): void
    {
        $courtId = $this->getJson('/api/courts')->json('data.0.id');

        $this->book($courtId)->assertCreated()->assertJsonPath('data.court.id', $courtId);
    }

    #[Test]
    public function plain_wrong_type_and_tampered_ids_are_rejected(): void
    {
        $tampered = substr($this->court->public_id, 0, -1).($this->court->public_id[-1] === 'A' ? 'B' : 'A');

        foreach ([$this->court->id, (string) $this->court->id, $this->court->venue->public_id, $tampered] as $courtId) {
            $this->book($courtId)->assertStatus(422)->assertJsonValidationErrors('court_id');
        }

        $this->getJson('/api/reports/venues?venue_id='.$this->court->venue->id)->assertStatus(422)->assertJsonValidationErrors('venue_id');
        $this->getJson('/api/courts?venue_id='.$this->court->venue->id)->assertStatus(422)->assertJsonValidationErrors('venue_id');
    }

    #[Test]
    public function the_overlap_error_names_the_booking_by_its_encrypted_id(): void
    {
        $existing = $this->book($this->court->public_id)->json('data.id');

        $message = $this->book($this->court->public_id, '10:30', '11:30')->assertStatus(409)->json('errors.slot.0');

        $this->assertStringContainsString($existing, $message);
        $this->assertDoesNotMatchRegularExpression('/#\d+/', $message);
    }

    #[Test]
    public function filters_and_pagination_links_keep_the_encrypted_venue_id(): void
    {
        $venueId = $this->court->venue->public_id;

        $response = $this->getJson("/api/reports/venues?month=12&year=2026&per_page=1&venue_id={$venueId}")->assertOk();

        $response->assertJsonPath('filters.venue_id', $venueId);
        $this->assertStringContainsString("venue_id={$venueId}", $response->json('links.first'));
    }

    #[Test]
    public function the_login_token_does_not_reveal_its_database_id(): void
    {
        User::factory()->create(['username' => 'asha', 'password' => 'secret-pass']);
        $this->app['auth']->forgetGuards();

        $response = $this->postJson('/api/auth/login', ['username' => 'asha', 'password' => 'secret-pass'])->assertOk();
        $this->assertOnlyEncryptedIds($response);
        $this->assertStringNotContainsString('|', $response->json('data.token'));

        $this->app['auth']->forgetGuards();
        $this->withToken($response->json('data.token'))->getJson('/api/courts')->assertOk();
    }
}
