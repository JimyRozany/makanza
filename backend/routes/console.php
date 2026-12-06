<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Phase 5 scheduled lifecycle jobs. Each service method is idempotent and row-locked.
Artisan::command('bookings:expire', function (\App\Services\BookingService $s) {
    $this->info('Expired bookings: '.$s->expirePastDue());
})->purpose('Expire pending bookings past their deadline');

Artisan::command('rentals:activate', function (\App\Services\RentalService $s) {
    $this->info('Activated rentals: '.$s->activateDueRentals());
})->purpose('Activate rentals whose start date has arrived');

Artisan::command('rentals:end', function (\App\Services\RentalService $s) {
    $this->info('Ended rentals: '.$s->endDueRentals());
})->purpose('End rentals whose end date has passed');

Artisan::command('payments:mark-overdue', function (\App\Services\RentPaymentService $s) {
    $this->info('Overdue payments: '.$s->markOverdue());
})->purpose('Mark unpaid rent payments past due date as overdue');

Artisan::command('notifications:dispatch-scheduled', function (\App\Services\NotificationBroadcastService $s) {
    $ids = $s->dueScheduledIds();
    foreach ($ids as $id) {
        \App\Jobs\SendNotificationBroadcast::dispatch($id);
    }
    $this->info('Dispatched broadcasts: '.count($ids));
})->purpose('Dispatch scheduled notification broadcasts that are due');

\Illuminate\Support\Facades\Schedule::command('notifications:dispatch-scheduled')->everyMinute()->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('bookings:expire')->everyFiveMinutes()->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('rentals:activate')->hourly()->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('rentals:end')->hourly()->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('payments:mark-overdue')->dailyAt('01:00')->withoutOverlapping();
