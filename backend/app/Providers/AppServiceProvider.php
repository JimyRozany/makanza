<?php

namespace App\Providers;

use App\Contracts\PushSender;
use App\Models\Banner;
use App\Models\Bed;
use App\Models\Booking;
use App\Models\CmsPage;
use App\Models\Commission;
use App\Models\ContactMessage;
use App\Models\Conversation;
use App\Models\DeviceToken;
use App\Models\Faq;
use App\Models\MaintenanceAttachment;
use App\Models\MaintenanceRequest;
use App\Models\NearbyPlace;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\Refund;
use App\Models\Rental;
use App\Models\RentalContract;
use App\Models\RentalListing;
use App\Models\RentPayment;
use App\Models\ReportExport;
use App\Models\Review;
use App\Models\Room;
use App\Models\SupportCase;
use App\Models\SupportCaseAttachment;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Models\ViewingAppointment;
use App\Policies\ConversationPolicy;
use App\Services\LoginHistoryRecorder;
use App\Services\Push\LogPushSender;
use App\Services\Push\NullPushSender;
use App\Services\UserActivityRecorder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Push provider boundary (Q28): `log` (default) or `null`; a real provider plugs in here.
        $this->app->bind(PushSender::class, fn () => match (config('push.driver')) {
            'null' => new NullPushSender,
            default => new LogPushSender,
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::morphMap([
            'user' => User::class,
            'property' => Property::class,
            'property_approval' => Property::class,
            'unit' => PropertyUnit::class,
            'room' => Room::class,
            'bed' => Bed::class,
            'listing' => RentalListing::class,
            'nearby_place' => NearbyPlace::class,
            'booking' => Booking::class,
            'rental' => Rental::class,
            'review' => Review::class,
            'rent_payment' => RentPayment::class,
            'commission' => Commission::class,
            'refund' => Refund::class,
            'maintenance_request' => MaintenanceRequest::class,
            'support_case' => SupportCase::class,
            'appointment' => ViewingAppointment::class,
            'verification_request' => VerificationRequest::class,
            'report_export' => ReportExport::class,
            'role' => Role::class,
            'cms_page' => CmsPage::class,
            'faq' => Faq::class,
            'banner' => Banner::class,
            'contact_message' => ContactMessage::class,
        ]);

        // 7.2-D: user activity feed (D39).
        UserActivityRecorder::listen();

        // Email links must open the Next.js website, not the API.
        ResetPassword::createUrlUsing(function (object $notifiable, string $token): string {
            return rtrim(config('app.frontend_url'), '/').'/reset-password?'.http_build_query([
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]);
        });

        VerifyEmail::createUrlUsing(function (object $notifiable): string {
            // Sign the real API route, then hand its parts to the website, which
            // forwards them to GET /api/v1/email/verify/{id}/{hash}.
            $signed = URL::temporarySignedRoute(
                'verification.verify',
                now()->addMinutes((int) config('auth.verification.expire', 60)),
                [
                    'id' => $notifiable->getKey(),
                    'hash' => sha1($notifiable->getEmailForVerification()),
                ],
            );
            parse_str((string) parse_url($signed, PHP_URL_QUERY), $query);

            return rtrim(config('app.frontend_url'), '/').'/verify-email?'.http_build_query([
                'id' => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
                'expires' => $query['expires'] ?? '',
                'signature' => $query['signature'] ?? '',
            ]);
        });

        // Register conversation & message policies
        Gate::policy(Conversation::class, ConversationPolicy::class);

        // Conversations resolve only for current participants (not-yours = 404, scenario 4).
        Route::bind('myConversation', fn (string $value) => Conversation::query()
            ->whereHas('participants', fn ($q) => $q->where('user_id', request()->user()->id)->whereNull('left_at'))
            ->findOrFail($value));

        // A device resolves only for its owner (someone else's id = 404).
        Route::bind('myDevice', fn (string $value) => DeviceToken::query()
            ->where('user_id', request()->user()->id)->findOrFail($value));

        // Admin routes intentionally resolve unscoped models; permission middleware and
        // policies authorize them. Every landlord route remains ownership-scoped (404).
        Route::bind('landlordProperty', fn (string $value) => request()->is('api/v1/admin/*')
            ? Property::query()->findOrFail($value)
            : request()->user()->properties()->findOrFail($value));
        Route::bind('landlordUnit', fn (string $value) => request()->is('api/v1/admin/*')
            ? PropertyUnit::query()->findOrFail($value)
            : PropertyUnit::query()->whereHas('property', fn ($q) => $q->where('landlord_id', request()->user()->id))->findOrFail($value));
        Route::bind('landlordRoom', fn (string $value) => request()->is('api/v1/admin/*')
            ? Room::query()->findOrFail($value)
            : Room::query()->whereHas('unit.property', fn ($q) => $q->where('landlord_id', request()->user()->id))->findOrFail($value));
        Route::bind('landlordBed', fn (string $value) => request()->is('api/v1/admin/*')
            ? Bed::query()->findOrFail($value)
            : Bed::query()->whereHas('room.unit.property', fn ($q) => $q->where('landlord_id', request()->user()->id))->findOrFail($value));
        Route::bind('landlordListing', fn (string $value) => RentalListing::query()
            ->where('created_by', request()->user()->id)->findOrFail($value));

        // Phase 5 resources are ownership-scoped on the tenant/landlord routes (not-yours = 404).
        Route::bind('tenantBooking', fn (string $value) => Booking::query()
            ->where('tenant_id', request()->user()->id)->findOrFail($value));
        Route::bind('tenantRental', fn (string $value) => Rental::query()
            ->where('student_id', request()->user()->id)->findOrFail($value));
        Route::bind('tenantRentPayment', fn (string $value) => RentPayment::query()
            ->where('student_id', request()->user()->id)->findOrFail($value));
        Route::bind('tenantContract', fn (string $value) => RentalContract::query()
            ->whereHas('rental', fn ($query) => $query->where('student_id', request()->user()->id))->findOrFail($value));
        Route::bind('tenantAppointment', fn (string $value) => ViewingAppointment::query()
            ->where('tenant_id', request()->user()->id)->findOrFail($value));
        Route::bind('tenantRefund', fn (string $value) => Refund::query()
            ->where('requested_by', request()->user()->id)->findOrFail($value));
        Route::bind('tenantMaintenance', fn (string $value) => MaintenanceRequest::query()
            ->where('student_id', request()->user()->id)->findOrFail($value));
        Route::bind('tenantMaintenanceAttachment', fn (string $value) => MaintenanceAttachment::query()
            ->whereHas('request', fn ($query) => $query->where('student_id', request()->user()->id))
            ->findOrFail($value));
        Route::bind('supportCase', fn (string $value) => SupportCase::query()
            ->where(function ($query): void {
                $query->where('opened_by', request()->user()->id)
                    ->orWhere('against_user_id', request()->user()->id);
            })
            ->findOrFail($value));
        Route::bind('supportAttachment', fn (string $value) => SupportCaseAttachment::query()
            ->whereHas('supportCase', fn ($query) => $query
                ->where('opened_by', request()->user()->id)
                ->orWhere('against_user_id', request()->user()->id))
            ->findOrFail($value));

        Route::bind('landlordBooking', fn (string $value) => Booking::query()
            ->whereHas('listing.unit.property', fn ($query) => $query->where('landlord_id', request()->user()->id))
            ->findOrFail($value));
        Route::bind('landlordRental', fn (string $value) => Rental::query()
            ->where('owner_id', request()->user()->id)->findOrFail($value));
        Route::bind('landlordRentPayment', fn (string $value) => RentPayment::query()
            ->where('owner_id', request()->user()->id)->findOrFail($value));
        Route::bind('landlordContract', fn (string $value) => RentalContract::query()
            ->whereHas('rental', fn ($query) => $query->where('owner_id', request()->user()->id))->findOrFail($value));
        Route::bind('landlordAppointment', fn (string $value) => ViewingAppointment::query()
            ->whereHas('listing.unit.property', fn ($query) => $query->where('landlord_id', request()->user()->id))
            ->findOrFail($value));
        Route::bind('landlordMaintenance', fn (string $value) => MaintenanceRequest::query()
            ->whereHas('property', fn ($query) => $query->where('landlord_id', request()->user()->id))
            ->findOrFail($value));
        Route::bind('landlordMaintenanceAttachment', fn (string $value) => MaintenanceAttachment::query()
            ->whereHas('request.property', fn ($query) => $query->where('landlord_id', request()->user()->id))
            ->findOrFail($value));

        // Writes: 30/min per user (docs/API_SPECIFICATION.md); reads are not limited here.
        RateLimiter::for('writes', fn (Request $request) => $request->isMethodSafe()
            ? Limit::none()
            : Limit::perMinute(30)->by($request->user()?->id ?: $request->ip()));

        // Bulk notification sends: 5/min per staff user (plus the recipients guard in the service).
        RateLimiter::for('broadcasts', fn (Request $request) => Limit::perMinute(5)->by($request->user()?->id ?: $request->ip()));

        // Public contact form: 5/min and 20/day per IP (plus a honeypot in the controller).
        RateLimiter::for('contact', fn (Request $request) => [Limit::perMinute(5)->by($request->ip()), Limit::perDay(20)->by($request->ip())]);

        // Image uploads are CPU heavy: 20/min per user.
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->id ?: $request->ip()));

        // Rate limiter for auth endpoints (login, register, password reset)
        RateLimiter::for('auth', function (Request $request) {
            $email = (string) $request->input('email', '');

            return Limit::perMinute(10)->by($email.'|'.$request->ip())
                ->response(function (Request $request, array $headers) use ($email) {
                    // 7.2-D: record the lock-out (hashed email when the account is unknown), then answer 429 as before.
                    $user = $email !== '' ? User::query()->where('email', $email)->first() : null;
                    app(LoginHistoryRecorder::class)->record('locked_out', $user, 'web', $email !== '' ? $email : null);

                    throw new ThrottleRequestsException('Too Many Attempts.', null, $headers);
                });
        });

        // Default API rate limiter
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
    }
}
