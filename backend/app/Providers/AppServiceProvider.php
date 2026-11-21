<?php

namespace App\Providers;

use App\Models\Bed;
use App\Models\Booking;
use App\Models\Commission;
use App\Models\NearbyPlace;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\Refund;
use App\Models\Rental;
use App\Models\RentalContract;
use App\Models\RentalListing;
use App\Models\RentPayment;
use App\Models\Room;
use App\Models\User;
use App\Models\ViewingAppointment;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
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
            'rent_payment' => RentPayment::class,
            'commission' => Commission::class,
            'refund' => Refund::class,
            'appointment' => ViewingAppointment::class,
        ]);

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

        // Writes: 30/min per user (docs/API_SPECIFICATION.md); reads are not limited here.
        RateLimiter::for('writes', fn (Request $request) => $request->isMethodSafe()
            ? Limit::none()
            : Limit::perMinute(30)->by($request->user()?->id ?: $request->ip()));

        // Image uploads are CPU heavy: 20/min per user.
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->id ?: $request->ip()));

        // Rate limiter for auth endpoints (login, register, password reset)
        RateLimiter::for('auth', function (Request $request) {
            $email = (string) $request->input('email', '');

            return Limit::perMinute(10)->by($email.'|'.$request->ip());
        });

        // Default API rate limiter
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
    }
}
