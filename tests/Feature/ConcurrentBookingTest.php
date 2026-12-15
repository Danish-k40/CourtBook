<?php

namespace Tests\Feature;

use App\Models\Court;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Real race-condition test: N separate PHP processes try to book overlapping
 * slots on the same court at the same instant. Exactly one must win.
 *
 * Uses a file-based SQLite DB (an in-memory DB can't be shared across processes).
 */
class ConcurrentBookingTest extends TestCase
{
    private const WORKERS = 10;

    private string $dbPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelBack(); // child processes use the real clock

        $this->dbPath = storage_path('framework/testing/race_'.getmypid().'.sqlite');
        @mkdir(dirname($this->dbPath), 0777, true);
        touch($this->dbPath);

        config(['database.connections.sqlite.database' => $this->dbPath]);
        DB::purge('sqlite');
        Artisan::call('migrate:fresh', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        @unlink($this->dbPath);
        parent::tearDown();
    }

    #[Test]
    public function only_one_of_many_simultaneous_overlapping_requests_succeeds(): void
    {
        $venue = Venue::factory()->create(['open_time' => '00:00:00', 'close_time' => '23:59:00']);
        $court = Court::factory()->for($venue)->create();
        $users = User::factory()->count(self::WORKERS)->create();
        $date = CarbonImmutable::now('Asia/Kolkata')->addDays(2)->toDateString();
        $startAt = microtime(true) + 3.0; // give every process time to boot

        $processes = $users->values()->map(function (User $user, int $i) use ($court, $date, $startAt) {
            // Alternate between two overlapping windows: 10:00–11:00 and 10:30–11:30
            [$start, $end] = $i % 2 === 0 ? ['10:00:00', '11:00:00'] : ['10:30:00', '11:30:00'];

            $process = new Process(
                [PHP_BINARY, base_path('tests/Support/reserve_worker.php'), $court->id, $user->id, $date, $start, $end, (string) $startAt],
                base_path(),
                ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $this->dbPath, 'APP_ENV' => 'testing', 'LOG_CHANNEL' => 'null'],
            );
            $process->setTimeout(60);
            $process->start();

            return $process;
        });

        $results = $processes->map(function (Process $p) {
            $p->wait();

            return trim($p->getOutput()).trim($p->getErrorOutput());
        });

        $ok = $results->filter(fn ($r) => str_starts_with($r, 'OK:'))->count();
        $conflicts = $results->filter(fn ($r) => $r === 'CONFLICT')->count();

        $this->assertSame(1, $ok, 'Exactly one booking must succeed. Results: '.$results->implode(' | '));
        $this->assertSame(self::WORKERS - 1, $conflicts, 'All other requests must get a conflict. Results: '.$results->implode(' | '));
        $this->assertSame(1, DB::table('bookings')->where('court_id', $court->id)->count());
    }
}
