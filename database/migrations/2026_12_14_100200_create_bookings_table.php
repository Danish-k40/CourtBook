<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('court_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('booking_date');          // local date in the venue's timezone
            $table->time('start_time');            // local time in the venue's timezone
            $table->time('end_time');
            $table->string('status', 20)->default('confirmed'); // confirmed | cancelled
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            // Required indexes
            $table->index(['court_id', 'booking_date'], 'bookings_court_date_idx');
            $table->index('booking_date', 'bookings_date_idx');
            $table->index(['court_id', 'booking_date', 'start_time', 'end_time'], 'bookings_court_date_time_idx');
            // Supports report queries: confirmed bookings in a date range
            $table->index(['status', 'booking_date'], 'bookings_status_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
