<?php

use App\Jobs\SendNotificationBroadcast;
use App\Models\LoginHistory;
use App\Models\User;
use App\Models\UserActivity;
use App\Services\Analytics\ReportExportService;
use App\Services\BookingService;
use App\Services\CampaignService;
use App\Services\Files\FileCatalog;
use App\Services\ListingStatistics;
use App\Services\ListingWorkflowService;
use App\Services\NotificationBroadcastService;
use App\Services\RentalService;
use App\Services\RentPaymentService;
use App\Services\SubscriptionService;
use App\Services\UserAccountService;
use App\Support\SettingsRegistry;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Phase 5 scheduled lifecycle jobs. Each service method is idempotent and row-locked.
Artisan::command('bookings:expire', function (BookingService $s) {
    $this->info('Expired bookings: '.$s->expirePastDue());
})->purpose('Expire pending bookings past their deadline');

Artisan::command('campaigns:tick', function (CampaignService $s) {
    $r = $s->tick();
    $this->info("Campaigns started: {$r['started']}, ended: {$r['ended']}; featured placements expired: {$r['unfeatured']}");
})->purpose('Start/end due campaigns and expire featured placements (8.2)');

Artisan::command('rentals:activate', function (RentalService $s) {
    $this->info('Activated rentals: '.$s->activateDueRentals());
})->purpose('Activate rentals whose start date has arrived');

Artisan::command('rentals:end', function (RentalService $s) {
    $this->info('Ended rentals: '.$s->endDueRentals());
})->purpose('End rentals whose end date has passed');

// Stage R R5 (D92, D98): subscription reminders, grace/end, and the Free plan listing period.
Artisan::command('subscriptions:remind', function (SubscriptionService $s) {
    $this->info('Subscription reminders sent: '.$s->remind());
})->purpose('Remind advertisers whose plan ends within subscription.reminder_days');

Artisan::command('subscriptions:expire', function (SubscriptionService $s) {
    $r = $s->expire();
    $this->info("Downgrades started: {$r['downgraded']}, in grace: {$r['grace']}, ended (Free): {$r['ended']}");
})->purpose('Start scheduled downgrades, move ended cycles to grace and ended graces to Free');

Artisan::command('listings:expire', function (ListingWorkflowService $s) {
    $this->info('Expired listings: '.$s->expireDue());
})->purpose('Expire published listings past their Free plan period');

Artisan::command('payments:mark-overdue', function (RentPaymentService $s) {
    $this->info('Overdue payments: '.$s->markOverdue());
})->purpose('Mark unpaid rent payments past due date as overdue');

Artisan::command('users:anonymize', function (SettingsRegistry $settings, UserAccountService $accounts) {
    // 7.2-C (D38): clear personal data of accounts deleted more than `retention.user_anonymize_after_days` ago.
    $days = $settings->value('retention.user_anonymize_after_days');
    if (! is_int($days) || $days < 1) {
        $this->info('retention.user_anonymize_after_days unset, nothing anonymized');

        return;
    }
    $count = 0;
    User::onlyTrashed()->whereNull('anonymized_at')->where('deleted_at', '<', now()->subDays($days))
        ->chunkById(100, function ($users) use ($accounts, &$count) {
            foreach ($users as $user) {
                $accounts->anonymize($user);
                $count++;
            }
        });
    $this->info("{$count} anonymized");
})->purpose('Anonymize soft-deleted users after the retention period');

Artisan::command('activity:prune', function (SettingsRegistry $settings) {
    // 7.2-D: retention for login_history / user_activities (unset setting = keep everything).
    foreach (['retention.login_history_days' => LoginHistory::class, 'retention.activity_days' => UserActivity::class] as $key => $model) {
        $days = $settings->value($key);
        $deleted = is_int($days) && $days > 0 ? $model::query()->where('created_at', '<', now()->subDays($days))->delete() : 0;
        $this->info("{$key}: ".(is_int($days) ? "{$deleted} deleted" : 'unset, nothing deleted'));
    }
})->purpose('Delete login history and user activity older than the retention settings');

Artisan::command('exports:expire', function (ReportExportService $exports) {
    // 7.4: ready exports past `expires_at` (retention.export_days) → expired, file deleted.
    $this->info($exports->expireDue().' expired');
})->purpose('Expire report exports past their retention period and delete their files');

Artisan::command('notifications:dispatch-scheduled', function (NotificationBroadcastService $s) {
    $ids = $s->dueScheduledIds();
    foreach ($ids as $id) {
        SendNotificationBroadcast::dispatch($id);
    }
    $this->info('Dispatched broadcasts: '.count($ids));
})->purpose('Dispatch scheduled notification broadcasts that are due');

Artisan::command('listing-views:prune', function (ListingStatistics $statistics, SettingsRegistry $settings) {
    // Stage R R7 (D96): dedupe rows are only needed for the current day; daily counts follow the retention setting.
    $days = $settings->value('retention.listing_views_days');
    $result = $statistics->prune(is_int($days) ? $days : null);
    $this->info("Listing view visits deleted: {$result['visits']}; daily counts deleted: {$result['daily']}");
})->purpose('Delete listing view dedupe rows of past days and daily view counts older than the retention setting');

Schedule::command('notifications:dispatch-scheduled')->everyMinute()->withoutOverlapping();
Schedule::command('campaigns:tick')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('bookings:expire')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('rentals:activate')->hourly()->withoutOverlapping();
Schedule::command('rentals:end')->hourly()->withoutOverlapping();
Schedule::command('subscriptions:expire')->hourly()->withoutOverlapping();
Schedule::command('listings:expire')->hourly()->withoutOverlapping();
Schedule::command('subscriptions:remind')->dailyAt('09:00')->withoutOverlapping();
Schedule::command('payments:mark-overdue')->dailyAt('01:00')->withoutOverlapping();
Schedule::command('activity:prune')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('listing-views:prune')->dailyAt('02:50')->withoutOverlapping();
Schedule::command('users:anonymize')->dailyAt('02:45')->withoutOverlapping();
Schedule::command('exports:expire')->dailyAt('03:00')->withoutOverlapping();

// 7.6: remove stored files no row references (older than 24 h so in-flight uploads are safe).
Artisan::command('files:cleanup-orphans {--dry-run : List the files without deleting them} {--hours=24 : Grace period in hours}', function (FileCatalog $catalog) {
    $orphans = $catalog->orphans((int) $this->option('hours'));
    foreach ($orphans as $file) {
        if (! $this->option('dry-run')) {
            Storage::disk($file['disk'])->delete($file['path']);
        }
        $this->line(($this->option('dry-run') ? '[dry-run] ' : 'deleted ').$file['disk'].':'.$file['path']);
    }
    $this->info(count($orphans).' orphan file(s)'.($this->option('dry-run') ? ' found.' : ' removed.'));
})->purpose('Delete stored files that no database row references');
Schedule::command('files:cleanup-orphans')->weeklyOn(0, '04:00');
