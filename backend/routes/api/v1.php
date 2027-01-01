<?php

use App\Http\Controllers\Api\V1\AbuseReportController;
use App\Http\Controllers\Api\V1\Admin\AbuseReportController as AdminAbuseReportController;
use App\Http\Controllers\Api\V1\Admin\AlertSubscriptionController;
use App\Http\Controllers\Api\V1\Admin\AmenityController as AdminAmenityController;
use App\Http\Controllers\Api\V1\Admin\AnalyticsController as AdminAnalyticsController;
use App\Http\Controllers\Api\V1\Admin\AppointmentController as AdminAppointmentController;
use App\Http\Controllers\Api\V1\Admin\AuditLogController;
use App\Http\Controllers\Api\V1\Admin\BannerController as AdminBannerController;
use App\Http\Controllers\Api\V1\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Api\V1\Admin\CampaignController as AdminCampaignController;
use App\Http\Controllers\Api\V1\Admin\CmsPageController as AdminCmsPageController;
use App\Http\Controllers\Api\V1\Admin\ContactMessageController as AdminContactMessageController;
use App\Http\Controllers\Api\V1\Admin\ContractController as AdminContractController;
use App\Http\Controllers\Api\V1\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Api\V1\Admin\CurrencyController as AdminCurrencyController;
use App\Http\Controllers\Api\V1\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\V1\Admin\DashboardGrowthController;
use App\Http\Controllers\Api\V1\Admin\FacultyController as AdminFacultyController;
use App\Http\Controllers\Api\V1\Admin\FaqController as AdminFaqController;
use App\Http\Controllers\Api\V1\Admin\FileController as AdminFileController;
use App\Http\Controllers\Api\V1\Admin\ListingController as AdminListingController;
use App\Http\Controllers\Api\V1\Admin\LocationController as AdminLocationController;
use App\Http\Controllers\Api\V1\Admin\MaintenanceRequestController as AdminMaintenanceRequestController;
use App\Http\Controllers\Api\V1\Admin\NearbyPlaceController as AdminNearbyPlaceController;
use App\Http\Controllers\Api\V1\Admin\NotificationBroadcastController;
use App\Http\Controllers\Api\V1\Admin\NotificationTemplateController;
use App\Http\Controllers\Api\V1\Admin\PlanController as AdminPlanController;
use App\Http\Controllers\Api\V1\Admin\PropertyController as AdminPropertyController;
use App\Http\Controllers\Api\V1\Admin\PropertyNearbyPlaceController;
use App\Http\Controllers\Api\V1\Admin\PropertyTypeController as AdminPropertyTypeController;
use App\Http\Controllers\Api\V1\Admin\ReferralController as AdminReferralController;
use App\Http\Controllers\Api\V1\Admin\RentalController as AdminRentalController;
use App\Http\Controllers\Api\V1\Admin\RentPaymentController as AdminRentPaymentController;
use App\Http\Controllers\Api\V1\Admin\ReportExportController as AdminReportExportController;
use App\Http\Controllers\Api\V1\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Api\V1\Admin\RoleController as AdminRoleController;
use App\Http\Controllers\Api\V1\Admin\StaffController as AdminStaffController;
use App\Http\Controllers\Api\V1\Admin\SubscriptionController as AdminSubscriptionController;
use App\Http\Controllers\Api\V1\Admin\SubscriptionRequestController as AdminSubscriptionRequestController;
use App\Http\Controllers\Api\V1\Admin\SupportCaseController as AdminSupportCaseController;
use App\Http\Controllers\Api\V1\Admin\UniversityController as AdminUniversityController;
use App\Http\Controllers\Api\V1\Admin\UserActivityController;
use App\Http\Controllers\Api\V1\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\V1\Admin\VerificationRequestController as AdminVerificationRequestController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\ProfileController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Auth\TokenController;
use App\Http\Controllers\Api\V1\Catalog\AmenityController;
use App\Http\Controllers\Api\V1\Catalog\CurrencyController;
use App\Http\Controllers\Api\V1\Catalog\FacultyController as PublicFacultyController;
use App\Http\Controllers\Api\V1\Catalog\ListingController as PublicListingController;
use App\Http\Controllers\Api\V1\Catalog\LocationController;
use App\Http\Controllers\Api\V1\Catalog\NearbyPlaceController as PublicNearbyPlaceController;
use App\Http\Controllers\Api\V1\Catalog\PlanController;
use App\Http\Controllers\Api\V1\Catalog\PropertyTypeController;
use App\Http\Controllers\Api\V1\Catalog\UniversityController as PublicUniversityController;
use App\Http\Controllers\Api\V1\CmsController;
use App\Http\Controllers\Api\V1\ConversationController;
use App\Http\Controllers\Api\V1\DeviceTokenController;
use App\Http\Controllers\Api\V1\Landlord\AppointmentController as LandlordAppointmentController;
use App\Http\Controllers\Api\V1\Landlord\BedController as AdminBedController;
use App\Http\Controllers\Api\V1\Landlord\BedController as LandlordBedController;
use App\Http\Controllers\Api\V1\Landlord\BookingController as LandlordBookingController;
use App\Http\Controllers\Api\V1\Landlord\ContractController as LandlordContractController;
use App\Http\Controllers\Api\V1\Landlord\DashboardController as LandlordDashboardController;
use App\Http\Controllers\Api\V1\Landlord\ListingController as LandlordListingController;
use App\Http\Controllers\Api\V1\Landlord\MaintenanceRequestController as LandlordMaintenanceRequestController;
use App\Http\Controllers\Api\V1\Landlord\PropertyController as LandlordPropertyController;
use App\Http\Controllers\Api\V1\Landlord\PropertyImageController as AdminPropertyImageController;
use App\Http\Controllers\Api\V1\Landlord\PropertyImageController as LandlordPropertyImageController;
use App\Http\Controllers\Api\V1\Landlord\RentalController as LandlordRentalController;
use App\Http\Controllers\Api\V1\Landlord\RentPaymentController as LandlordRentPaymentController;
use App\Http\Controllers\Api\V1\Landlord\RoomController as AdminRoomController;
use App\Http\Controllers\Api\V1\Landlord\RoomController as LandlordRoomController;
use App\Http\Controllers\Api\V1\Landlord\StatisticsController as LandlordStatisticsController;
use App\Http\Controllers\Api\V1\Landlord\SubscriptionController as LandlordSubscriptionController;
use App\Http\Controllers\Api\V1\Landlord\UnitController as AdminUnitController;
use App\Http\Controllers\Api\V1\Landlord\UnitController as LandlordUnitController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ReferralController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\SettingsController;
use App\Http\Controllers\Api\V1\SupportCaseController;
use App\Http\Controllers\Api\V1\Tenant\AppointmentController as TenantAppointmentController;
use App\Http\Controllers\Api\V1\Tenant\BookingController as TenantBookingController;
use App\Http\Controllers\Api\V1\Tenant\ContractController as TenantContractController;
use App\Http\Controllers\Api\V1\Tenant\DashboardController as TenantDashboardController;
use App\Http\Controllers\Api\V1\Tenant\FavoriteController as TenantFavoriteController;
use App\Http\Controllers\Api\V1\Tenant\MaintenanceRequestController as TenantMaintenanceRequestController;
use App\Http\Controllers\Api\V1\Tenant\RentalController as TenantRentalController;
use App\Http\Controllers\Api\V1\Tenant\RentPaymentController as TenantRentPaymentController;
use App\Http\Controllers\Api\V1\Tenant\StudentProfileController;
use App\Http\Controllers\Api\V1\VerificationRequestController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 Routes
|--------------------------------------------------------------------------
|
| Base path: /api/v1
|
*/

// Health check
Route::get('/health', function () {
    $dbConnected = true;
    try {
        DB::connection()->getPdo();
    } catch (Throwable $e) {
        $dbConnected = false;
    }

    $status = $dbConnected ? 'ok' : 'degraded';

    return response()->json([
        'status' => $status,
        'timestamp' => now()->toIso8601String(),
        'services' => [
            'database' => $dbConnected ? 'connected' : 'disconnected',
        ],
    ], $dbConnected ? 200 : 503);
});

// Public reference data (active records only)
Route::middleware(['throttle:api'])->group(function () {
    Route::get('/settings/public', [SettingsController::class, 'public']);
    // 8.1 CMS (published/active only, localized by Accept-Language)
    Route::get('/cms/pages/{key}', [CmsController::class, 'page'])->where('key', '[a-z0-9-]{1,190}');
    Route::get('/faqs', [CmsController::class, 'faqs']);
    Route::get('/banners', [CmsController::class, 'banners']);
    Route::post('/contact-messages', [CmsController::class, 'contact'])->middleware('throttle:contact');
    Route::get('/locations', [LocationController::class, 'index']);
    Route::get('/locations/{id}', [LocationController::class, 'show'])->whereNumber('id');
    Route::get('/property-types', [PropertyTypeController::class, 'index']);
    Route::get('/plans', [PlanController::class, 'index']);
    Route::get('/amenities', [AmenityController::class, 'index']);
    Route::get('/currencies', [CurrencyController::class, 'index']);
    Route::get('/universities', [PublicUniversityController::class, 'index']);
    Route::get('/universities/{id}', [PublicUniversityController::class, 'show'])->whereNumber('id');
    Route::get('/faculties', [PublicFacultyController::class, 'index']);
    Route::get('/nearby-places', [PublicNearbyPlaceController::class, 'index']);
    Route::get('/listings', [PublicListingController::class, 'index']);
    Route::get('/listings/featured', [PublicListingController::class, 'featured']);
    Route::get('/listings/{slug}', [PublicListingController::class, 'show'])->where('slug', '[A-Za-z0-9-]+');
    Route::get('/listings/{slug}/reviews', [PublicListingController::class, 'reviews'])->where('slug', '[A-Za-z0-9-]+');
    Route::post('/listings/{slug}/views', [PublicListingController::class, 'recordView'])->where('slug', '[A-Za-z0-9-]+');
});

// Guest Auth Routes (Rate limited)
Route::middleware(['throttle:auth'])->group(function () {
    Route::post('/register', RegisterController::class);
    Route::post('/login', [LoginController::class, 'login']);
    Route::post('/auth/token', TokenController::class);
    Route::post('/forgot-password', [PasswordResetController::class, 'forgotPassword']);
    Route::post('/reset-password', [PasswordResetController::class, 'resetPassword']);
});

// Signed email verification
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');

// Authenticated Routes (Sanctum + Active User)
Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'logout']);

    // In-app notifications (own only)
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->middleware('throttle:writes');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])
        ->where('notification', '[0-9a-fA-F-]{36}')->middleware('throttle:writes');

    // Conversations & messages (participants only; students open, both roles reply)
    Route::get('/conversations', [ConversationController::class, 'index']);
    Route::post('/conversations', [ConversationController::class, 'store'])->middleware(['role:tenant', 'seeker.verified', 'throttle:writes']);
    Route::get('/conversations/{myConversation}/messages', [ConversationController::class, 'messages'])->whereNumber('myConversation');
    Route::post('/conversations/{myConversation}/messages', [ConversationController::class, 'send'])->whereNumber('myConversation')->middleware('throttle:writes');
    Route::post('/conversations/{myConversation}/read', [ConversationController::class, 'read'])->whereNumber('myConversation')->middleware('throttle:writes');

    // Device tokens (own only; API contract for the separately built mobile app)
    Route::get('/devices', [DeviceTokenController::class, 'index']);
    Route::post('/devices', [DeviceTokenController::class, 'store'])->middleware('throttle:writes');
    Route::delete('/devices/{myDevice}', [DeviceTokenController::class, 'destroy'])->whereNumber('myDevice')->middleware('throttle:writes');

    // Abuse reports
    Route::post('/reports', [AbuseReportController::class, 'store'])->middleware('throttle:writes');

    // Reviews (own, rental-linked)
    Route::get('/reviews', [ReviewController::class, 'index']);
    Route::post('/reviews', [ReviewController::class, 'store'])->middleware('throttle:writes');
    Route::match(['put', 'patch'], '/reviews/{review}', [ReviewController::class, 'update'])->whereNumber('review')->middleware('throttle:writes');
    Route::delete('/reviews/{review}', [ReviewController::class, 'destroy'])->whereNumber('review')->middleware('throttle:writes');

    // Support cases (opener or complaint/dispute counterparty)
    Route::get('/support-cases', [SupportCaseController::class, 'index']);
    Route::post('/support-cases', [SupportCaseController::class, 'store'])->middleware('throttle:writes');
    Route::get('/support-cases/{supportCase}', [SupportCaseController::class, 'show'])->whereNumber('supportCase');
    Route::post('/support-cases/{supportCase}/messages', [SupportCaseController::class, 'message'])->whereNumber('supportCase')->middleware('throttle:writes');
    Route::post('/support-cases/{supportCase}/attachments', [SupportCaseController::class, 'attachment'])->whereNumber('supportCase')->middleware('throttle:uploads');
    Route::post('/support-cases/{supportCase}/reopen', [SupportCaseController::class, 'reopen'])->whereNumber('supportCase')->middleware('throttle:writes');
    Route::get('/support-attachments/{supportAttachment}/download', [SupportCaseController::class, 'download'])->whereNumber('supportAttachment');

    // Profile & Password
    Route::get('/me', [ProfileController::class, 'show']);
    Route::patch('/me', [ProfileController::class, 'update']);
    Route::put('/me/password', [ProfileController::class, 'updatePassword']);
    Route::get('/me/referral', [ReferralController::class, 'show']);
    Route::post('/me/advertiser', [ProfileController::class, 'enableAdvertiser'])->middleware('throttle:writes');

    // Email verification notification
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'sendNotification'])
        ->middleware('throttle:6,1');

    // Admin reference data: gated by permission (not role) so finer admin roles can be added later.
    Route::prefix('admin')->group(function () {
        Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('permission:audit_logs.view');
        Route::get('dashboard', AdminDashboardController::class)->middleware('permission:dashboard.view');
        Route::get('dashboard/growth', DashboardGrowthController::class)->middleware('permission:dashboard.view');
        Route::middleware('permission:users.view')->group(function () {
            Route::get('users', [AdminUserController::class, 'index']);
            Route::get('users/{user}', [AdminUserController::class, 'show'])->whereNumber('user');
        });
        Route::middleware('permission:users.verify|properties.verify')->group(function () {
            Route::get('verification-requests', [AdminVerificationRequestController::class, 'index']);
            Route::get('verification-requests/{verification}', [AdminVerificationRequestController::class, 'show'])->whereNumber('verification');
            Route::get('verification-requests/{verification}/documents/{document}', [AdminVerificationRequestController::class, 'document'])->whereNumber(['verification', 'document']);
            Route::middleware('throttle:writes')->group(function () {
                Route::post('verification-requests/{verification}/approve', [AdminVerificationRequestController::class, 'approve'])->whereNumber('verification');
                Route::post('verification-requests/{verification}/reject', [AdminVerificationRequestController::class, 'reject'])->whereNumber('verification');
                Route::post('verification-requests/{verification}/request-info', [AdminVerificationRequestController::class, 'requestInfo'])->whereNumber('verification');
            });
        });
        Route::get('users/{user}/activity', [UserActivityController::class, 'activity'])->whereNumber('user')->middleware('permission:users.view_activity');
        Route::get('login-history', [UserActivityController::class, 'loginHistory'])->middleware('permission:login_history.view');
        Route::post('users', [AdminUserController::class, 'store'])->middleware(['permission:users.create', 'throttle:writes']);
        Route::patch('users/{user}', [AdminUserController::class, 'update'])->whereNumber('user')->middleware(['permission:users.update', 'throttle:writes']);
        Route::delete('users/{user}', [AdminUserController::class, 'destroy'])->whereNumber('user')->middleware(['permission:users.delete', 'throttle:writes']);
        Route::middleware(['permission:users.manage', 'throttle:writes'])->group(function () {
            Route::post('users/{user}/suspend', [AdminUserController::class, 'suspend'])->whereNumber('user');
            Route::post('users/{user}/activate', [AdminUserController::class, 'activate'])->whereNumber('user');
        });
        Route::middleware(['permission:users.block', 'throttle:writes'])->group(function () {
            Route::post('users/{user}/block', [AdminUserController::class, 'block'])->whereNumber('user');
            Route::post('users/{user}/unblock', [AdminUserController::class, 'unblock'])->whereNumber('user');
        });
        Route::middleware('permission:reports.view')->group(function () {
            Route::get('reports', [AdminAbuseReportController::class, 'index']);
            Route::get('reports/{report}', [AdminAbuseReportController::class, 'show'])->whereNumber('report');
        });
        Route::middleware(['permission:reports.handle', 'throttle:writes'])->group(function () {
            Route::post('reports/{report}/resolve', [AdminAbuseReportController::class, 'resolve'])->whereNumber('report');
            Route::post('reports/{report}/dismiss', [AdminAbuseReportController::class, 'dismiss'])->whereNumber('report');
        });
        Route::middleware('permission:reviews.view')->group(function () {
            Route::get('reviews', [AdminReviewController::class, 'index']);
            Route::get('reviews/{review}', [AdminReviewController::class, 'show'])->whereNumber('review');
        });
        Route::middleware(['permission:reviews.moderate', 'throttle:writes'])->group(function () {
            Route::post('reviews/{review}/hide', [AdminReviewController::class, 'hide'])->whereNumber('review');
            Route::post('reviews/{review}/restore', [AdminReviewController::class, 'restore'])->whereNumber('review');
            Route::delete('reviews/{review}', [AdminReviewController::class, 'destroy'])->whereNumber('review');
        });
        Route::middleware('permission:maintenance.view_all')->group(function () {
            Route::get('maintenance-requests', [AdminMaintenanceRequestController::class, 'index']);
            Route::get('maintenance-requests/{maintenance}', [AdminMaintenanceRequestController::class, 'show'])->whereNumber('maintenance');
            Route::get('maintenance-attachments/{maintenanceAttachment}/download', [AdminMaintenanceRequestController::class, 'download'])->whereNumber('maintenanceAttachment');
            Route::post('maintenance-requests/{maintenance}/comments', [AdminMaintenanceRequestController::class, 'comment'])->whereNumber('maintenance')->middleware('throttle:writes');
            Route::post('maintenance-requests/{maintenance}/attachments', [AdminMaintenanceRequestController::class, 'attachment'])->whereNumber('maintenance')->middleware('throttle:uploads');
        });
        Route::middleware(['permission:maintenance.manage', 'throttle:writes'])->group(function () {
            Route::post('maintenance-requests/{maintenance}/start', [AdminMaintenanceRequestController::class, 'start'])->whereNumber('maintenance');
            Route::post('maintenance-requests/{maintenance}/resolve', [AdminMaintenanceRequestController::class, 'resolve'])->whereNumber('maintenance');
            Route::post('maintenance-requests/{maintenance}/reject', [AdminMaintenanceRequestController::class, 'reject'])->whereNumber('maintenance');
        });
        Route::middleware(['permission:maintenance.assign', 'throttle:writes'])->group(function () {
            Route::post('maintenance-requests/{maintenance}/assign', [AdminMaintenanceRequestController::class, 'assign'])->whereNumber('maintenance');
        });
        Route::middleware('permission:tickets.view|complaints.view|disputes.view')->group(function () {
            Route::get('support-cases', [AdminSupportCaseController::class, 'index']);
            // Staff routes load cases by id, not through the party-scoped `supportCase` binding (BE-1).
            Route::get('support-cases/{supportCaseId}', [AdminSupportCaseController::class, 'show'])->whereNumber('supportCaseId');
            Route::get('support-attachments/{supportAttachmentId}/download', [AdminSupportCaseController::class, 'download'])->whereNumber('supportAttachmentId');
        });
        // Staff-only writes: parties use the /support-cases routes (BE-2).
        Route::middleware(['permission:tickets.manage|complaints.manage|disputes.manage', 'throttle:writes'])->group(function () {
            Route::post('support-cases/{supportCaseId}/messages', [AdminSupportCaseController::class, 'message'])->whereNumber('supportCaseId');
            Route::post('support-cases/{supportCaseId}/status', [AdminSupportCaseController::class, 'status'])->whereNumber('supportCaseId');
            Route::post('support-cases/{supportCaseId}/attachments', [AdminSupportCaseController::class, 'attachment'])->whereNumber('supportCaseId')->middleware('throttle:uploads');
        });
        Route::middleware(['permission:support.assign', 'throttle:writes'])->group(function () {
            Route::post('support-cases/{supportCaseId}/assign', [AdminSupportCaseController::class, 'assign'])->whereNumber('supportCaseId');
        });
        Route::middleware('permission:universities.manage')->group(function () {
            Route::get('universities', [AdminUniversityController::class, 'index']);
            Route::post('universities', [AdminUniversityController::class, 'store']);
            Route::get('universities/{university}', [AdminUniversityController::class, 'show'])->whereNumber('university');
            Route::match(['put', 'patch'], 'universities/{university}', [AdminUniversityController::class, 'update'])->whereNumber('university');
            Route::get('universities/{university}/faculties', [AdminFacultyController::class, 'index'])->whereNumber('university');
            Route::post('universities/{university}/faculties', [AdminFacultyController::class, 'store'])->whereNumber('university');
            Route::get('faculties/{faculty}', [AdminFacultyController::class, 'show'])->whereNumber('faculty');
            Route::match(['put', 'patch'], 'faculties/{faculty}', [AdminFacultyController::class, 'update'])->whereNumber('faculty');
        });
        Route::middleware('permission:nearby_places.manage')->group(function () {
            Route::get('nearby-places', [AdminNearbyPlaceController::class, 'index']);
            Route::post('nearby-places', [AdminNearbyPlaceController::class, 'store']);
            Route::get('nearby-places/{nearbyPlace}', [AdminNearbyPlaceController::class, 'show'])->whereNumber('nearbyPlace');
            Route::match(['put', 'patch'], 'nearby-places/{nearbyPlace}', [AdminNearbyPlaceController::class, 'update'])->whereNumber('nearbyPlace');
            Route::get('properties/{property}/nearby-places', [PropertyNearbyPlaceController::class, 'show'])->whereNumber('property');
            Route::put('properties/{property}/nearby-places', [PropertyNearbyPlaceController::class, 'update'])->whereNumber('property')->middleware('throttle:writes');
        });
        Route::middleware('permission:notification_templates.manage')->group(function () {
            Route::get('notification-templates', [NotificationTemplateController::class, 'index']);
            Route::post('notification-templates', [NotificationTemplateController::class, 'store'])->middleware('throttle:writes');
            Route::get('notification-templates/{template}', [NotificationTemplateController::class, 'show'])->whereNumber('template');
            Route::match(['put', 'patch'], 'notification-templates/{template}', [NotificationTemplateController::class, 'update'])->whereNumber('template')->middleware('throttle:writes');
        });
        Route::middleware('permission:notifications.view')->group(function () {
            Route::get('notifications/broadcasts', [NotificationBroadcastController::class, 'index']);
            Route::get('notifications/broadcasts/{broadcast}', [NotificationBroadcastController::class, 'show'])->whereNumber('broadcast');
            Route::get('notifications/broadcasts/{broadcast}/deliveries', [NotificationBroadcastController::class, 'deliveries'])->whereNumber('broadcast');
        });
        Route::middleware('permission:notifications.send')->group(function () {
            Route::post('notifications/broadcasts', [NotificationBroadcastController::class, 'store'])->middleware('throttle:broadcasts');
            Route::post('notifications/broadcasts/{broadcast}/cancel', [NotificationBroadcastController::class, 'cancel'])->whereNumber('broadcast')->middleware('throttle:writes');
        });
        Route::middleware('permission:alerts.receive')->group(function () {
            Route::get('alert-subscriptions', [AlertSubscriptionController::class, 'show']);
            Route::put('alert-subscriptions', [AlertSubscriptionController::class, 'update'])->middleware('throttle:writes');
        });
        Route::middleware('permission:listings.view_all')->group(function () {
            Route::get('listings', [AdminListingController::class, 'index']);
            Route::get('listings/{listing}', [AdminListingController::class, 'show'])->whereNumber('listing');
        });
        Route::middleware(['permission:listings.moderate', 'throttle:writes'])->prefix('listings/{listing}')->whereNumber('listing')->group(function () {
            Route::post('approve', [AdminListingController::class, 'approve']);
            Route::post('reject', [AdminListingController::class, 'reject']);
            Route::post('suspend', [AdminListingController::class, 'suspend']);
            Route::post('restore', [AdminListingController::class, 'restore']);
            Route::post('edit-reviewed', [AdminListingController::class, 'editReviewed']);
        });

        // 8.1 CMS administration
        Route::middleware('permission:cms_pages.manage')->group(function () {
            Route::get('cms-pages', [AdminCmsPageController::class, 'index']);
            Route::get('cms-pages/{cmsPage}', [AdminCmsPageController::class, 'show'])->whereNumber('cmsPage');
            Route::middleware('throttle:writes')->group(function () {
                Route::post('cms-pages', [AdminCmsPageController::class, 'store']);
                Route::match(['put', 'patch'], 'cms-pages/{cmsPage}', [AdminCmsPageController::class, 'update'])->whereNumber('cmsPage');
                Route::delete('cms-pages/{cmsPage}', [AdminCmsPageController::class, 'destroy'])->whereNumber('cmsPage');
            });
        });
        Route::middleware('permission:faqs.manage')->group(function () {
            Route::get('faqs', [AdminFaqController::class, 'index']);
            Route::get('faqs/{faq}', [AdminFaqController::class, 'show'])->whereNumber('faq');
            Route::middleware('throttle:writes')->group(function () {
                Route::post('faqs', [AdminFaqController::class, 'store']);
                Route::put('faqs/order', [AdminFaqController::class, 'order']);
                Route::match(['put', 'patch'], 'faqs/{faq}', [AdminFaqController::class, 'update'])->whereNumber('faq');
                Route::delete('faqs/{faq}', [AdminFaqController::class, 'destroy'])->whereNumber('faq');
            });
        });
        Route::middleware('permission:banners.manage')->group(function () {
            Route::get('banners', [AdminBannerController::class, 'index']);
            Route::get('banners/{banner}', [AdminBannerController::class, 'show'])->whereNumber('banner');
            Route::post('banners', [AdminBannerController::class, 'store'])->middleware('throttle:uploads');
            Route::post('banners/{banner}/image', [AdminBannerController::class, 'image'])->whereNumber('banner')->middleware('throttle:uploads');
            Route::middleware('throttle:writes')->group(function () {
                Route::match(['put', 'patch'], 'banners/{banner}', [AdminBannerController::class, 'update'])->whereNumber('banner');
                Route::delete('banners/{banner}', [AdminBannerController::class, 'destroy'])->whereNumber('banner');
            });
        });
        Route::middleware('permission:contact_messages.manage')->group(function () {
            Route::get('contact-messages', [AdminContactMessageController::class, 'index']);
            Route::get('contact-messages/{contactMessage}', [AdminContactMessageController::class, 'show'])->whereNumber('contactMessage');
            Route::post('contact-messages/{contactMessage}/status', [AdminContactMessageController::class, 'status'])->whereNumber('contactMessage')->middleware('throttle:writes');
        });

        // 7.6 file catalog (no paths/URLs; only property images and finished exports can be deleted by hand).
        Route::get('files', [AdminFileController::class, 'index'])->middleware('permission:files.view');
        Route::delete('files/{kind}/{id}', [AdminFileController::class, 'destroy'])->whereNumber('id')
            ->middleware(['permission:files.delete', 'throttle:writes']);

        // 7.5 staff accounts and roles (anti-escalation in StaffService / RoleService, D50).
        Route::middleware('permission:staff.manage')->group(function () {
            Route::get('staff', [AdminStaffController::class, 'index']);
            Route::get('staff/{staff}', [AdminStaffController::class, 'show'])->whereNumber('staff');
            Route::get('staff/{staff}/activity', [AdminStaffController::class, 'activity'])->whereNumber('staff');
            Route::middleware('throttle:writes')->group(function () {
                Route::post('staff', [AdminStaffController::class, 'store']);
                Route::patch('staff/{staff}', [AdminStaffController::class, 'update'])->whereNumber('staff');
                Route::post('staff/{staff}/suspend', [AdminStaffController::class, 'suspend'])->whereNumber('staff');
                Route::post('staff/{staff}/activate', [AdminStaffController::class, 'activate'])->whereNumber('staff');
                Route::put('staff/{staff}/roles', [AdminStaffController::class, 'roles'])->whereNumber('staff');
            });
        });
        Route::middleware('permission:roles.manage')->group(function () {
            Route::get('roles', [AdminRoleController::class, 'index']);
            Route::get('roles/{role}', [AdminRoleController::class, 'show'])->whereNumber('role');
            Route::get('permissions', [AdminRoleController::class, 'permissions']);
            Route::middleware('throttle:writes')->group(function () {
                Route::post('roles', [AdminRoleController::class, 'store']);
                Route::put('roles/{role}', [AdminRoleController::class, 'update'])->whereNumber('role');
                Route::delete('roles/{role}', [AdminRoleController::class, 'destroy'])->whereNumber('role');
            });
        });

        // 7.4 analytics and exports (per-report `analytics.*` permission is checked in the controllers).
        Route::get('analytics/{report}', AdminAnalyticsController::class)
            ->whereIn('report', ['users', 'properties', 'occupancy', 'bookings', 'financial', 'maintenance'])
            ->middleware('permission:analytics.users|analytics.properties|analytics.occupancy|analytics.bookings|analytics.financial|analytics.maintenance');
        Route::middleware('permission:exports.create|exports.download_all')->group(function () {
            Route::get('exports', [AdminReportExportController::class, 'index']);
            Route::get('exports/{export}', [AdminReportExportController::class, 'show'])->whereNumber('export');
            Route::get('exports/{export}/download', [AdminReportExportController::class, 'download'])->whereNumber('export');
        });
        Route::post('exports', [AdminReportExportController::class, 'store'])->middleware(['permission:exports.create', 'throttle:writes']);

        Route::middleware('permission:bookings.view_all|requests.view_all')->group(function () {
            Route::get('bookings', [AdminBookingController::class, 'index']);
            Route::get('bookings/{booking}', [AdminBookingController::class, 'show'])->whereNumber('booking');
            Route::get('appointments', [AdminAppointmentController::class, 'index']);
            Route::get('appointments/{appointment}', [AdminAppointmentController::class, 'show'])->whereNumber('appointment');
        });
        Route::middleware(['permission:bookings.manage', 'throttle:writes'])->prefix('bookings/{booking}')->whereNumber('booking')->group(function () {
            Route::post('accept', [AdminBookingController::class, 'accept']);
            Route::post('reject', [AdminBookingController::class, 'reject']);
            Route::post('cancel', [AdminBookingController::class, 'cancel']);
            Route::post('complete', [AdminBookingController::class, 'complete']);
        });

        Route::middleware('permission:rentals.view_all')->group(function () {
            Route::get('rentals', [AdminRentalController::class, 'index']);
            Route::get('rentals/{rental}', [AdminRentalController::class, 'show'])->whereNumber('rental');
            Route::get('rentals/{rental}/contracts', [AdminContractController::class, 'index'])->whereNumber('rental');
        });
        Route::middleware(['permission:rentals.manage', 'throttle:writes'])->prefix('rentals/{rental}')->whereNumber('rental')->group(function () {
            Route::post('end', [AdminRentalController::class, 'end']);
            Route::post('cancel', [AdminRentalController::class, 'cancel']);
        });

        Route::get('contracts/{contract}/download', [AdminContractController::class, 'download'])
            ->whereNumber('contract')->middleware('permission:contracts.view');
        Route::middleware(['permission:contracts.review', 'throttle:writes'])->prefix('contracts/{contract}')->whereNumber('contract')->group(function () {
            Route::post('approve', [AdminContractController::class, 'approve']);
            Route::post('reject', [AdminContractController::class, 'reject']);
        });

        Route::middleware('permission:payments.view')->group(function () {
            Route::get('rent-payments', [AdminRentPaymentController::class, 'index']);
            Route::get('rent-payments/summary', [AdminRentPaymentController::class, 'summary']);
            Route::get('rent-payments/{rentPayment}', [AdminRentPaymentController::class, 'show'])->whereNumber('rentPayment');
        });
        Route::post('rent-payments/{rentPayment}/record', [AdminRentPaymentController::class, 'record'])
            ->whereNumber('rentPayment')->middleware(['permission:payments.record', 'throttle:writes']);

        // Stage R R5 subscriptions (D90, D92): plans, the manual payment queue and subscription cycles.
        Route::middleware('permission:plans.manage')->group(function () {
            Route::get('plans', [AdminPlanController::class, 'index']);
            Route::post('plans', [AdminPlanController::class, 'store'])->middleware('throttle:writes');
            Route::get('plans/{plan}', [AdminPlanController::class, 'show'])->whereNumber('plan');
            Route::match(['put', 'patch'], 'plans/{plan}', [AdminPlanController::class, 'update'])->whereNumber('plan')->middleware('throttle:writes');
        });
        Route::middleware('permission:subscriptions.view_all')->group(function () {
            Route::get('subscriptions', [AdminSubscriptionController::class, 'index']);
            Route::get('subscription-requests', [AdminSubscriptionRequestController::class, 'index']);
            Route::get('subscription-requests/{subscriptionRequest}', [AdminSubscriptionRequestController::class, 'show'])->whereNumber('subscriptionRequest');
            Route::get('subscription-requests/{subscriptionRequest}/receipt', [AdminSubscriptionRequestController::class, 'receipt'])->whereNumber('subscriptionRequest');
        });
        Route::middleware(['permission:subscriptions.review', 'throttle:writes'])->prefix('subscription-requests/{subscriptionRequest}')->whereNumber('subscriptionRequest')->group(function () {
            Route::post('approve', [AdminSubscriptionRequestController::class, 'approve']);
            Route::post('reject', [AdminSubscriptionRequestController::class, 'reject']);
        });

        Route::middleware('permission:locations.manage')->group(function () {
            Route::apiResource('locations', AdminLocationController::class)->except('destroy');
        });
        Route::middleware('permission:property_types.manage')->group(function () {
            Route::apiResource('property-types', AdminPropertyTypeController::class)->except('destroy')
                ->parameters(['property-types' => 'propertyType']);
        });
        Route::middleware('permission:amenities.manage')->group(function () {
            Route::apiResource('amenities', AdminAmenityController::class)->except('destroy');
        });
        Route::middleware('permission:properties.view_all')->group(function () {
            Route::get('properties', [AdminPropertyController::class, 'index']);
            Route::get('properties/{property}', [AdminPropertyController::class, 'show'])->whereNumber('property');
        });
        Route::middleware('permission:properties.manage')->group(function () {
            Route::post('properties', [AdminPropertyController::class, 'store']);
            Route::match(['put', 'patch'], 'properties/{property}', [AdminPropertyController::class, 'update'])->whereNumber('property');
            Route::delete('properties/{property}', [AdminPropertyController::class, 'destroy'])->whereNumber('property');
            Route::post('properties/{property}/restore', [AdminPropertyController::class, 'restore'])->whereNumber('property');
        });
        // 8.5 campaign analytics
        Route::get('marketing/campaigns/{campaign}/analytics', [AdminCampaignController::class, 'analytics'])->whereNumber('campaign')->middleware('permission:marketing_analytics.view');
        // 8.4 referrals (#43)
        Route::middleware('permission:referrals.view')->group(function () {
            Route::get('referrals', [AdminReferralController::class, 'index']);
            Route::get('referrals/{referral}', [AdminReferralController::class, 'show'])->whereNumber('referral');
        });
        // 8.3 coupons (#42)
        Route::middleware('permission:coupons.manage')->group(function () {
            Route::get('coupons', [AdminCouponController::class, 'index']);
            Route::post('coupons', [AdminCouponController::class, 'store']);
            Route::get('coupons/{coupon}', [AdminCouponController::class, 'show'])->whereNumber('coupon');
            Route::match(['put', 'patch'], 'coupons/{coupon}', [AdminCouponController::class, 'update'])->whereNumber('coupon');
            Route::post('coupons/{coupon}/disable', [AdminCouponController::class, 'disable'])->whereNumber('coupon');
        });
        // 8.2 campaigns (#41)
        Route::middleware('permission:campaigns.manage')->group(function () {
            Route::get('campaigns', [AdminCampaignController::class, 'index']);
            Route::post('campaigns', [AdminCampaignController::class, 'store']);
            Route::get('campaigns/{campaign}', [AdminCampaignController::class, 'show'])->whereNumber('campaign');
            Route::match(['put', 'patch'], 'campaigns/{campaign}', [AdminCampaignController::class, 'update'])->whereNumber('campaign');
            Route::post('campaigns/{campaign}/start', [AdminCampaignController::class, 'start'])->whereNumber('campaign');
            Route::post('campaigns/{campaign}/end', [AdminCampaignController::class, 'end'])->whereNumber('campaign');
        });
        // Stage R R6 (D94): featuring moved from properties to listings.
        Route::middleware(['permission:listings.feature', 'throttle:writes'])->group(function () {
            Route::post('listings/{listing}/feature', [AdminListingController::class, 'feature'])->whereNumber('listing');
            Route::post('listings/{listing}/unfeature', [AdminListingController::class, 'unfeature'])->whereNumber('listing');
        });
        Route::prefix('properties/{landlordProperty}')->middleware(['permission:units.manage', 'throttle:writes'])->group(function () {
            Route::get('units', [AdminUnitController::class, 'index']);
        });
        Route::prefix('units/{landlordUnit}')->middleware(['permission:units.manage', 'throttle:writes'])->group(function () {
            Route::get('/', [AdminUnitController::class, 'show']);
            Route::match(['put', 'patch'], '/', [AdminUnitController::class, 'update']);
            Route::get('rooms', [AdminRoomController::class, 'index']);
            Route::post('rooms', [AdminRoomController::class, 'store']);
        });
        Route::prefix('rooms/{landlordRoom}')->middleware(['permission:units.manage', 'throttle:writes'])->group(function () {
            Route::get('/', [AdminRoomController::class, 'show']);
            Route::match(['put', 'patch'], '/', [AdminRoomController::class, 'update']);
            Route::delete('/', [AdminRoomController::class, 'destroy']);
            Route::post('restore', [AdminRoomController::class, 'restore']);
            Route::get('beds', [AdminBedController::class, 'index']);
            Route::post('beds', [AdminBedController::class, 'store']);
        });
        Route::prefix('beds/{landlordBed}')->middleware(['permission:units.manage', 'throttle:writes'])->group(function () {
            Route::get('/', [AdminBedController::class, 'show']);
            Route::match(['put', 'patch'], '/', [AdminBedController::class, 'update']);
            Route::delete('/', [AdminBedController::class, 'destroy']);
            Route::post('restore', [AdminBedController::class, 'restore']);
        });
        Route::prefix('properties/{landlordProperty}/images')->middleware(['permission:properties.manage', 'throttle:writes'])->group(function () {
            Route::get('/', [AdminPropertyImageController::class, 'index']);
            Route::post('/', [AdminPropertyImageController::class, 'store'])->middleware('throttle:uploads');
            Route::put('order', [AdminPropertyImageController::class, 'reorder']);
            Route::patch('{image}', [AdminPropertyImageController::class, 'update'])->whereNumber('image');
            Route::post('{image}/cover', [AdminPropertyImageController::class, 'cover'])->whereNumber('image');
            Route::delete('{image}', [AdminPropertyImageController::class, 'destroy'])->whereNumber('image');
        });
        Route::middleware('permission:settings.manage')->group(function () {
            Route::get('settings', [SettingsController::class, 'index']);
            Route::put('settings', [SettingsController::class, 'update']);
            Route::apiResource('currencies', AdminCurrencyController::class)->except('destroy');
        });
        Route::prefix('settings/security')->middleware('permission:settings.security.manage')->group(function () {
            Route::get('/', [SettingsController::class, 'security']);
            Route::put('/', [SettingsController::class, 'updateSecurity']);
        });
    });

    // Role-protected test ping endpoints
    Route::prefix('admin')->middleware(['role:platform_owner'])->group(function () {
        Route::get('/ping', fn () => response()->json(['data' => ['message' => 'admin pong']]));
    });

    Route::prefix('landlord')->middleware(['role:landlord', 'throttle:writes'])->group(function () {
        Route::get('verification-requests', [VerificationRequestController::class, 'index']);
        Route::post('verification-requests', [VerificationRequestController::class, 'store'])->middleware('throttle:uploads');
        Route::get('/ping', fn () => response()->json(['data' => ['message' => 'landlord pong']]));

        Route::get('dashboard', LandlordDashboardController::class);
        // Stage R R5 (D90, D92, D98): plan, usage and manual subscription requests; buying a plan needs verification (D106).
        Route::get('subscription', [LandlordSubscriptionController::class, 'show']);
        Route::get('subscription/quote', [LandlordSubscriptionController::class, 'quote']);
        Route::post('subscription/keep-listing', [LandlordSubscriptionController::class, 'keepListing']);
        Route::get('subscription-requests', [LandlordSubscriptionController::class, 'requests']);
        Route::post('subscription-requests', [LandlordSubscriptionController::class, 'store'])->middleware(['advertiser.verified', 'throttle:uploads']);
        Route::post('subscription-requests/{subscriptionRequest}/cancel', [LandlordSubscriptionController::class, 'cancel'])->whereNumber('subscriptionRequest');
        Route::get('subscription-requests/{subscriptionRequest}/receipt', [LandlordSubscriptionController::class, 'receipt'])->whereNumber('subscriptionRequest');
        Route::get('bookings', [LandlordBookingController::class, 'index']);
        Route::get('bookings/{landlordBooking}', [LandlordBookingController::class, 'show']);
        Route::post('bookings/{landlordBooking}/accept', [LandlordBookingController::class, 'accept'])->middleware('advertiser.verified');
        Route::post('bookings/{landlordBooking}/reject', [LandlordBookingController::class, 'reject']);
        Route::post('bookings/{landlordBooking}/cancel', [LandlordBookingController::class, 'cancel']);
        Route::post('bookings/{landlordBooking}/complete', [LandlordBookingController::class, 'complete'])->middleware('advertiser.verified');
        Route::get('appointments', [LandlordAppointmentController::class, 'index']);
        Route::post('appointments', [LandlordAppointmentController::class, 'store'])->middleware('advertiser.verified');
        Route::post('appointments/{landlordAppointment}/confirm', [LandlordAppointmentController::class, 'confirm'])->middleware('advertiser.verified');
        Route::post('appointments/{landlordAppointment}/cancel', [LandlordAppointmentController::class, 'cancel']);
        Route::post('appointments/{landlordAppointment}/complete', [LandlordAppointmentController::class, 'complete']);
        Route::post('appointments/{landlordAppointment}/no-show', [LandlordAppointmentController::class, 'noShow']);
        Route::get('rentals', [LandlordRentalController::class, 'index']);
        Route::get('rentals/{landlordRental}', [LandlordRentalController::class, 'show']);
        Route::post('rentals/{landlordRental}/end', [LandlordRentalController::class, 'end']);
        Route::post('rentals/{landlordRental}/cancel', [LandlordRentalController::class, 'cancel']);
        Route::get('maintenance-requests', [LandlordMaintenanceRequestController::class, 'index']);
        Route::get('maintenance-requests/{landlordMaintenance}', [LandlordMaintenanceRequestController::class, 'show'])->whereNumber('landlordMaintenance');
        Route::post('maintenance-requests/{landlordMaintenance}/start', [LandlordMaintenanceRequestController::class, 'start'])->whereNumber('landlordMaintenance')->middleware('throttle:writes');
        Route::post('maintenance-requests/{landlordMaintenance}/resolve', [LandlordMaintenanceRequestController::class, 'resolve'])->whereNumber('landlordMaintenance')->middleware('throttle:writes');
        Route::post('maintenance-requests/{landlordMaintenance}/reject', [LandlordMaintenanceRequestController::class, 'reject'])->whereNumber('landlordMaintenance')->middleware('throttle:writes');
        Route::post('maintenance-requests/{landlordMaintenance}/assign', [LandlordMaintenanceRequestController::class, 'assign'])->whereNumber('landlordMaintenance')->middleware('throttle:writes');
        Route::post('maintenance-requests/{landlordMaintenance}/comments', [LandlordMaintenanceRequestController::class, 'comment'])->whereNumber('landlordMaintenance')->middleware('throttle:writes');
        Route::post('maintenance-requests/{landlordMaintenance}/attachments', [LandlordMaintenanceRequestController::class, 'attachment'])->whereNumber('landlordMaintenance')->middleware('throttle:uploads');
        Route::get('maintenance-attachments/{landlordMaintenanceAttachment}/download', [LandlordMaintenanceRequestController::class, 'download'])->whereNumber('landlordMaintenanceAttachment');
        Route::get('rentals/{landlordRental}/contracts', [LandlordContractController::class, 'index']);
        Route::post('rentals/{landlordRental}/contracts', [LandlordContractController::class, 'store'])->middleware('throttle:uploads');
        Route::get('contracts/{landlordContract}/download', [LandlordContractController::class, 'download']);
        Route::get('rent-payments', [LandlordRentPaymentController::class, 'index']);
        Route::get('rent-payments/{landlordRentPayment}', [LandlordRentPaymentController::class, 'show']);
        Route::post('rent-payments/{landlordRentPayment}/confirm', [LandlordRentPaymentController::class, 'confirm']);
        Route::post('rent-payments/{landlordRentPayment}/reject', [LandlordRentPaymentController::class, 'rejectReport']);
        Route::match(['put', 'patch'], 'rent-payments/{landlordRentPayment}', [LandlordRentPaymentController::class, 'update']);

        Route::get('listings', [LandlordListingController::class, 'index']);
        Route::post('listings', [LandlordListingController::class, 'store']);
        Route::get('listings/{landlordListing}', [LandlordListingController::class, 'show']);
        Route::get('listings/{landlordListing}/stats', [LandlordStatisticsController::class, 'listing']);
        Route::get('stats', [LandlordStatisticsController::class, 'overview']);
        Route::match(['put', 'patch'], 'listings/{landlordListing}', [LandlordListingController::class, 'update']);
        Route::post('listings/{landlordListing}/submit', [LandlordListingController::class, 'submit'])->middleware('advertiser.verified');
        Route::post('listings/{landlordListing}/pause', [LandlordListingController::class, 'pause']);
        Route::post('listings/{landlordListing}/resume', [LandlordListingController::class, 'resume'])->middleware('advertiser.verified');
        Route::post('listings/{landlordListing}/archive', [LandlordListingController::class, 'archive']);
        Route::post('listings/{landlordListing}/renew', [LandlordListingController::class, 'renew'])->middleware('advertiser.verified');
        Route::post('listings/{landlordListing}/close', [LandlordListingController::class, 'close']);
        Route::post('listings/{landlordListing}/feature', [LandlordListingController::class, 'feature'])->middleware('advertiser.verified');

        Route::apiResource('properties', LandlordPropertyController::class)
            ->parameters(['properties' => 'landlordProperty']);
        Route::post('properties/{landlordProperty}/restore', [LandlordPropertyController::class, 'restore']);
        Route::get('properties/{landlordProperty}/units', [LandlordUnitController::class, 'index']);
        Route::get('units/{landlordUnit}/rooms', [LandlordRoomController::class, 'index']);
        Route::post('units/{landlordUnit}/rooms', [LandlordRoomController::class, 'store']);
        Route::get('rooms/{landlordRoom}', [LandlordRoomController::class, 'show']);
        Route::match(['put', 'patch'], 'rooms/{landlordRoom}', [LandlordRoomController::class, 'update']);
        Route::delete('rooms/{landlordRoom}', [LandlordRoomController::class, 'destroy']);
        Route::post('rooms/{landlordRoom}/restore', [LandlordRoomController::class, 'restore']);
        Route::get('rooms/{landlordRoom}/beds', [LandlordBedController::class, 'index']);
        Route::post('rooms/{landlordRoom}/beds', [LandlordBedController::class, 'store']);
        Route::get('beds/{landlordBed}', [LandlordBedController::class, 'show']);
        Route::match(['put', 'patch'], 'beds/{landlordBed}', [LandlordBedController::class, 'update']);
        Route::delete('beds/{landlordBed}', [LandlordBedController::class, 'destroy']);
        Route::post('beds/{landlordBed}/restore', [LandlordBedController::class, 'restore']);

        Route::get('properties/{landlordProperty}/images', [LandlordPropertyImageController::class, 'index']);
        Route::post('properties/{landlordProperty}/images', [LandlordPropertyImageController::class, 'store'])
            ->middleware('throttle:uploads');
        Route::put('properties/{landlordProperty}/images/order', [LandlordPropertyImageController::class, 'reorder']);
        Route::patch('properties/{landlordProperty}/images/{image}', [LandlordPropertyImageController::class, 'update'])->whereNumber('image');
        Route::post('properties/{landlordProperty}/images/{image}/cover', [LandlordPropertyImageController::class, 'cover'])->whereNumber('image');
        Route::delete('properties/{landlordProperty}/images/{image}', [LandlordPropertyImageController::class, 'destroy'])->whereNumber('image');

        Route::get('units/{landlordUnit}', [LandlordUnitController::class, 'show']);
        Route::match(['put', 'patch'], 'units/{landlordUnit}', [LandlordUnitController::class, 'update']);
    });

    Route::prefix('tenant')->middleware(['role:tenant'])->group(function () {
        Route::get('verification-requests', [VerificationRequestController::class, 'index']);
        Route::post('verification-requests', [VerificationRequestController::class, 'store'])->middleware(['throttle:writes', 'throttle:uploads']);
        Route::get('/ping', fn () => response()->json(['data' => ['message' => 'tenant pong']]));

        Route::get('dashboard', TenantDashboardController::class);
        Route::get('favorites', [TenantFavoriteController::class, 'index']);
        Route::post('favorites', [TenantFavoriteController::class, 'store'])->middleware('throttle:writes');
        Route::delete('favorites/{listing}', [TenantFavoriteController::class, 'destroy'])->whereNumber('listing');
        Route::get('bookings', [TenantBookingController::class, 'index']);
        Route::post('bookings', [TenantBookingController::class, 'store'])->middleware(['seeker.verified', 'throttle:writes']);
        Route::get('bookings/{tenantBooking}', [TenantBookingController::class, 'show']);
        Route::post('bookings/{tenantBooking}/cancel', [TenantBookingController::class, 'cancel'])->middleware('throttle:writes');
        Route::get('appointments', [TenantAppointmentController::class, 'index']);
        Route::post('appointments', [TenantAppointmentController::class, 'store'])->middleware(['seeker.verified', 'throttle:writes']);
        Route::get('appointments/{tenantAppointment}', [TenantAppointmentController::class, 'show']);
        Route::post('appointments/{tenantAppointment}/confirm', [TenantAppointmentController::class, 'confirm'])->middleware('throttle:writes');
        Route::post('appointments/{tenantAppointment}/cancel', [TenantAppointmentController::class, 'cancel'])->middleware('throttle:writes');
        Route::get('rentals', [TenantRentalController::class, 'index']);
        Route::get('rentals/{tenantRental}', [TenantRentalController::class, 'show']);
        Route::post('rentals/{tenantRental}/cancel', [TenantRentalController::class, 'cancel'])->middleware('throttle:writes');
        Route::get('maintenance-requests', [TenantMaintenanceRequestController::class, 'index']);
        Route::post('maintenance-requests', [TenantMaintenanceRequestController::class, 'store'])->middleware('throttle:writes');
        Route::get('maintenance-requests/{tenantMaintenance}', [TenantMaintenanceRequestController::class, 'show'])->whereNumber('tenantMaintenance');
        Route::post('maintenance-requests/{tenantMaintenance}/comments', [TenantMaintenanceRequestController::class, 'comment'])->whereNumber('tenantMaintenance')->middleware('throttle:writes');
        Route::post('maintenance-requests/{tenantMaintenance}/attachments', [TenantMaintenanceRequestController::class, 'attachment'])->whereNumber('tenantMaintenance')->middleware('throttle:uploads');
        Route::get('maintenance-attachments/{tenantMaintenanceAttachment}/download', [TenantMaintenanceRequestController::class, 'download'])->whereNumber('tenantMaintenanceAttachment');
        Route::get('rentals/{tenantRental}/contracts', [TenantContractController::class, 'index']);
        Route::post('rentals/{tenantRental}/contracts', [TenantContractController::class, 'store'])->middleware('throttle:uploads');
        Route::get('contracts/{tenantContract}/download', [TenantContractController::class, 'download']);
        Route::get('rent-payments', [TenantRentPaymentController::class, 'index']);
        Route::get('rent-payments/{tenantRentPayment}', [TenantRentPaymentController::class, 'show']);
        Route::post('rent-payments/{tenantRentPayment}/report-paid', [TenantRentPaymentController::class, 'reportPaid'])->middleware('throttle:writes');
        Route::get('student-profile', [StudentProfileController::class, 'show']);
        Route::put('student-profile', [StudentProfileController::class, 'update'])->middleware('throttle:writes');
    });
});
