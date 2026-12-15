<?php

/**
 * Child process used by ConcurrentBookingTest.
 * Boots the app, waits for a shared start timestamp (a crude barrier so all workers
 * hit the DB at the same instant), then tries to reserve the slot.
 *
 * Usage: php reserve_worker.php <court_id> <user_id> <date> <start> <end> <start_at_microtime>
 */

use App\DTOs\Booking\CreateBookingData;
use App\Exceptions\Booking\SlotUnavailableException;
use App\Services\Booking\BookingService;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $courtId, $userId, $date, $start, $end, $startAt] = $argv;

while (microtime(true) < (float) $startAt) {
    usleep(200);
}

try {
    $booking = $app->make(BookingService::class)->reserve(
        new CreateBookingData((int) $userId, (int) $courtId, $date, $start, $end),
    );
    echo 'OK:'.$booking->id;
} catch (SlotUnavailableException) {
    echo 'CONFLICT';
} catch (Throwable $e) {
    echo 'ERROR:'.$e::class.':'.$e->getMessage();
}
