<?php

namespace Database\Seeders;

use App\Enums\AppointmentStatus;
use App\Enums\BookingStatus;
use App\Enums\LandlordVerificationStatus;
use App\Enums\RentalListingStatus;
use App\Enums\RentalMode;
use App\Enums\RentalStatus;
use App\Enums\RentPaymentStatus;
use App\Enums\UserStatus;
use App\Models\Bed;
use App\Models\Booking;
use App\Models\Currency;
use App\Models\Faculty;
use App\Models\Favorite;
use App\Models\LandlordProfile;
use App\Models\Location;
use App\Models\Plan;
use App\Models\Property;
use App\Models\PropertyImage;
use App\Models\PropertyType;
use App\Models\PropertyUnit;
use App\Models\Rental;
use App\Models\RentalListing;
use App\Models\RentPayment;
use App\Models\Room;
use App\Models\Setting;
use App\Models\StudentProfile;
use App\Models\Subscription;
use App\Models\SubscriptionRequest;
use App\Models\University;
use App\Models\User;
use App\Models\ViewingAppointment;
use App\Queries\ListingSearch;
use App\Services\ConversationService;
use App\Services\ListingFeatureService;
use App\Services\ListingPriority;
use App\Services\Notifier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * DEMO data for local development / manual testing of every dashboard (never run in production:
 * DatabaseSeeder only calls it in local/testing). All accounts use the password `Password123!`.
 * Idempotent: demo accounts and activity are created once; demo listing images are repaired on reruns.
 */
class DevDemoDataSeeder extends Seeder
{
    private const PASSWORD = 'Password123!';

    public function run(): void
    {
        if (! User::query()->where('email', 'landlord2@makanza.local')->exists()) {
            DB::transaction(function (): void {
                $this->currency();
                $users = $this->users();
                $this->staff();
                $listings = $this->properties($users);
                $this->activity($users, $listings);
                $this->subscriptions($users);
            });
        }

        $this->ensureDemoListingImages();
    }

    private function ensureDemoListingImages(): void
    {
        $ownerIds = User::query()
            ->whereIn('email', ['landlord@makanza.local', 'landlord2@makanza.local'])
            ->pluck('id');
        if ($ownerIds->isEmpty()) {
            return;
        }

        $propertyIds = DB::table('rental_listings')
            ->join('property_units', 'property_units.id', '=', 'rental_listings.unit_id')
            ->whereIn('rental_listings.created_by', $ownerIds)
            ->where('rental_listings.status', RentalListingStatus::Published->value)
            ->distinct()
            ->pluck('property_units.property_id');

        foreach (Property::query()->whereIn('id', $propertyIds)->get() as $property) {
            $image = PropertyImage::query()
                ->where('property_id', $property->id)
                ->where('is_cover', true)
                ->first();

            if ($image === null) {
                $image = PropertyImage::query()
                    ->where('property_id', $property->id)
                    ->orderBy('sort_order')
                    ->first();
                if ($image !== null) {
                    $image->forceFill(['is_cover' => true])->save();
                }
            }

            if ($image !== null) {
                $disk = Storage::disk($image->disk);
                if (! $disk->exists($image->path) && ! $disk->put($image->path, $this->demoCoverImage($property->id))) {
                    throw new \RuntimeException("Could not restore the demo cover image for property {$property->id}.");
                }

                continue;
            }

            $diskName = (string) config('media.disk', 'public');
            $path = "properties/{$property->id}/demo-cover.jpg";
            $disk = Storage::disk($diskName);
            if (! $disk->put($path, $this->demoCoverImage($property->id))) {
                throw new \RuntimeException("Could not create the demo cover image for property {$property->id}.");
            }

            (new PropertyImage)->forceFill([
                'property_id' => $property->id,
                'uploaded_by' => $property->landlord_id,
                'disk' => $diskName,
                'path' => $path,
                'original_name' => 'demo-cover.jpg',
                'mime_type' => 'image/jpeg',
                'size_bytes' => $disk->size($path),
                'width' => 800,
                'height' => 600,
                'alt_text' => 'Demo property cover',
                'sort_order' => 1,
                'is_cover' => true,
            ])->save();
        }
    }

    private function demoCoverImage(int $propertyId): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            throw new \RuntimeException('GD is required to generate local demo property images.');
        }

        $image = imagecreatetruecolor(800, 600);
        if ($image === false) {
            throw new \RuntimeException('Could not create a local demo property image.');
        }

        $wall = imagecolorallocate($image, 235, 238, 230);
        $ground = imagecolorallocate($image, 99, 132, 105);
        $building = imagecolorallocate($image, 205, 190, 163);
        $roof = imagecolorallocate($image, 70 + ($propertyId % 40), 88, 82);
        $window = imagecolorallocate($image, 121, 171, 183);
        $door = imagecolorallocate($image, 117, 92, 70);

        imagefill($image, 0, 0, $wall);
        imagefilledrectangle($image, 0, 430, 800, 600, $ground);
        imagefilledrectangle($image, 185, 225, 615, 490, $building);
        imagefilledpolygon($image, [150, 230, 400, 90, 650, 230], 3, $roof);
        imagefilledrectangle($image, 240, 280, 330, 365, $window);
        imagefilledrectangle($image, 470, 280, 560, 365, $window);
        imagefilledrectangle($image, 360, 355, 440, 490, $door);

        ob_start();
        try {
            $saved = imagejpeg($image, null, 85);
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($image);
        }

        if (! $saved || ! is_string($bytes) || $bytes === '') {
            throw new \RuntimeException('Could not encode a local demo property image.');
        }

        return $bytes;
    }

    private function currency(): void
    {
        Currency::query()->firstOrCreate(['code' => 'EGP'], ['name' => 'Egyptian Pound', 'symbol' => 'E£', 'minor_unit' => 2, 'is_active' => true]);
    }

    /** @return array<string, User> */
    private function users(): array
    {
        $landlord = User::query()->where('email', 'landlord@makanza.local')->firstOrFail();
        $tenant = User::query()->where('email', 'tenant@makanza.local')->firstOrFail();

        $landlord2 = $this->user('landlord2@makanza.local', 'Mona Hassan', '+201000000011', 'landlord');
        LandlordProfile::query()->firstOrCreate(['user_id' => $landlord2->id], [
            'display_name' => 'Hassan Student Housing', 'bio' => 'Furnished apartments near Cairo universities.',
            'contact_phone' => '+201000000011', 'contact_email' => 'landlord2@makanza.local',
            'verification_status' => LandlordVerificationStatus::Verified,
        ]);

        $cairoU = University::query()->firstOrCreate(['slug' => 'cairo-university'], [
            'name' => 'Cairo University', 'name_translations' => ['ar' => 'جامعة القاهرة'], 'location_id' => Location::query()->where('slug', 'giza')->value('id'),
            'latitude' => 30.0262, 'longitude' => 31.2087, 'is_active' => true,
        ]);
        $ainShams = University::query()->firstOrCreate(['slug' => 'ain-shams-university'], [
            'name' => 'Ain Shams University', 'name_translations' => ['ar' => 'جامعة عين شمس'], 'location_id' => Location::query()->where('slug', 'nasr-city')->value('id'),
            'latitude' => 30.0775, 'longitude' => 31.2857, 'is_active' => true,
        ]);
        $fayoumU = University::query()->firstOrCreate(['slug' => 'fayoum-university'], [
            'name' => 'Fayoum University', 'name_translations' => ['ar' => 'جامعة الفيوم'], 'location_id' => Location::query()->where('slug', 'faiyum')->value('id'),
            'latitude' => 29.3225, 'longitude' => 30.8500, 'is_active' => true,
        ]);
        $faculties = [];
        foreach ([[$cairoU, 'engineering', 'Engineering', 'الهندسة'], [$ainShams, 'medicine', 'Medicine', 'الطب'], [$fayoumU, 'science', 'Science', 'العلوم']] as [$uni, $slug, $name, $ar]) {
            $faculties[$uni->id] = Faculty::query()->firstOrCreate(['university_id' => $uni->id, 'slug' => $slug], [
                'name' => $name, 'name_translations' => ['ar' => $ar], 'is_active' => true,
            ]);
        }

        $tenant2 = $this->user('tenant2@makanza.local', 'Omar Khaled', '+201000000012', 'tenant');
        $tenant3 = $this->user('tenant3@makanza.local', 'Salma Adel', '+201000000013', 'tenant');
        $tenant4 = $this->user('tenant4@makanza.local', 'Youssef Nabil', '+201000000014', 'tenant');

        foreach ([[$tenant, $cairoU, 3, 'verified'], [$tenant2, $ainShams, 2, 'verified'], [$tenant3, $fayoumU, 1, 'pending'], [$tenant4, $cairoU, 4, 'unverified']] as $i => [$user, $uni, $year, $verification]) {
            $profile = StudentProfile::query()->where('user_id', $user->id)->first() ?? new StudentProfile;
            $profile->forceFill([
                'user_id' => $user->id,
                'university_id' => $uni->id, 'faculty_id' => $faculties[$uni->id]->id,
                'student_number' => sprintf('2026%04d', $i + 1), 'year_of_study' => $year,
                'verification_status' => $verification, 'verified_at' => $verification === 'verified' ? now() : null,
            ])->save();
        }

        return compact('landlord', 'landlord2', 'tenant', 'tenant2', 'tenant3', 'tenant4');
    }

    /** Staff accounts to try the admin dashboard with each permission subset. */
    private function staff(): void
    {
        foreach ([
            ['moderator@makanza.local', 'Demo Moderator', 'moderator'],
            ['finance@makanza.local', 'Demo Finance', 'finance'],
            ['support@makanza.local', 'Demo Support Agent', 'support_agent'],
            ['content@makanza.local', 'Demo Content Manager', 'content_manager'],
        ] as [$email, $name, $role]) {
            $this->user($email, $name, null, $role);
        }
    }

    private function user(string $email, string $name, ?string $phone, string $role): User
    {
        $user = User::query()->firstOrCreate(['email' => $email], [
            'name' => $name, 'phone' => $phone, 'password' => Hash::make(self::PASSWORD), 'locale' => 'en',
            'status' => UserStatus::Active, 'email_verified_at' => now(),
        ]);
        $user->syncRoles([$role]);

        return $user;
    }

    /**
     * Stage R D101/D102: one property = one hidden unit; listings are sale or rent offers on it.
     *
     * @param  array<string, User>  $u
     * @return array<string, RentalListing>
     */
    private function properties(array $u): array
    {
        $type = fn (string $key): int => (int) PropertyType::query()->where('key', $key)->value('id');
        $loc = fn (string $slug): int => (int) Location::query()->where('slug', $slug)->value('id');

        /** @param array<string, mixed> $specs */
        $make = function (User $owner, string $typeKey, string $locSlug, string $title, float $lat, float $lng, array $specs = []) use ($type, $loc): PropertyUnit {
            $property = Property::factory()->ownedBy($owner)->create([
                'property_type_id' => $type($typeKey), 'location_id' => $loc($locSlug), 'title' => $title,
                'description' => "$title — close to transport, services and shops.", 'address_line' => fake()->streetAddress(),
                'latitude' => $lat, 'longitude' => $lng,
            ]);

            return PropertyUnit::factory()->create($specs + [
                'property_id' => $property->id, 'name' => 'Main', 'bedrooms' => 2, 'bathrooms' => 1, 'area_sqm' => 90,
                'floor' => random_int(1, 6), 'rental_mode' => RentalMode::WholeUnit, 'furnishing' => 'furnished', 'max_occupants' => 4,
            ]);
        };
        /** @param array<string, mixed> $extra */
        $list = function (PropertyUnit $unit, User $owner, string $title, string $price, RentalListingStatus $status, string $purpose = 'rent', ?string $audience = 'family', array $extra = []) {
            $rent = $purpose === 'rent';

            return RentalListing::factory()->create($extra + [
                'unit_id' => $unit->id, 'purpose' => $purpose, 'audience' => $rent ? $audience : null,
                'created_by' => $owner->id, 'title' => $title, 'slug' => Str::slug($title).'-'.$purpose.'-'.$unit->id,
                'description' => "$title. Contact the owner for details.", 'price_amount' => $price,
                'currency_code' => 'EGP', 'status' => $status,
                'min_duration_months' => $rent ? 6 : null,
                'available_from' => $rent ? now()->toDateString() : null,
                'submitted_at' => $status === RentalListingStatus::Draft ? null : now(),
                'published_at' => in_array($status, [RentalListingStatus::Published, RentalListingStatus::Paused], true) ? now() : null,
            ]);
        };

        $maadiA = $make($u['landlord'], 'apartment', 'maadi', 'Maadi Garden Apartment', 29.9602, 31.2569, ['bedrooms' => 2, 'area_sqm' => 110]);
        $maadiB = $make($u['landlord'], 'apartment', 'maadi', 'Maadi Family Flat', 29.9611, 31.2581, ['bedrooms' => 3, 'area_sqm' => 140]);
        $nasrC = $make($u['landlord'], 'studio', 'nasr-city', 'Nasr City Studio 1', 30.0561, 31.3301, ['bedrooms' => 0, 'area_sqm' => 45, 'max_occupants' => 2]);
        $nasrD = $make($u['landlord'], 'studio', 'nasr-city', 'Nasr City Studio 2', 30.0570, 31.3310, ['bedrooms' => 0, 'area_sqm' => 42, 'max_occupants' => 2]);
        $saleApt = $make($u['landlord'], 'apartment', 'nasr-city', 'Nasr City Apartment for Sale', 30.0590, 31.3350, ['bedrooms' => 3, 'area_sqm' => 160, 'furnishing' => 'unfurnished']);
        $shared = $make($u['landlord2'], 'apartment', 'dokki', 'Dokki Shared Flat', 30.0384, 31.2118, ['bedrooms' => 3, 'rental_mode' => RentalMode::PerRoom, 'max_occupants' => 4]);
        $bedFlat = $make($u['landlord2'], 'apartment', 'dokki', 'Dokki Student Beds', 30.0390, 31.2125, ['bedrooms' => 2, 'rental_mode' => RentalMode::PerBed, 'max_occupants' => 6]);
        $faiyum = $make($u['landlord2'], 'apartment', 'faiyum', 'Faiyum University Residence', 29.3084, 30.8428, ['bedrooms' => 2]);
        $villa = $make($u['landlord2'], 'villa', 'giza', 'Giza Standalone Villa', 30.0131, 31.2089, ['bedrooms' => 5, 'bathrooms' => 3, 'area_sqm' => 350, 'floors_count' => 2]);
        $shop = $make($u['landlord2'], 'shop', 'dokki', 'Dokki Street Shop', 30.0378, 31.2101, [
            'bedrooms' => 0, 'furnishing' => null, 'max_occupants' => null, 'floor' => 0, 'area_sqm' => 60,
            'frontage_width_m' => 6.5, 'utilities' => ['electricity' => true, 'water' => true, 'bathroom' => true], 'allowed_activity' => 'Retail, pharmacy or café',
        ]);

        Room::factory()->create(['unit_id' => $shared->id, 'name' => 'Room A', 'capacity' => 2, 'price_amount' => '3800']);
        Room::factory()->create(['unit_id' => $shared->id, 'name' => 'Room B', 'capacity' => 1, 'price_amount' => '3500']);
        $bedRoom = Room::factory()->create(['unit_id' => $bedFlat->id, 'name' => 'Bedroom 1', 'capacity' => 3]);
        foreach (['Bed 1' => '1600', 'Bed 2' => '1600', 'Bed 3' => '1500'] as $label => $price) {
            Bed::factory()->create(['room_id' => $bedRoom->id, 'label' => $label, 'price_amount' => $price]);
        }

        return [
            'maadiA' => $list($maadiA, $u['landlord'], 'Bright 2-bedroom apartment in Maadi', '9500', RentalListingStatus::Published, extra: ['deposit_amount' => '9500', 'included_utilities' => ['water']]),
            'maadiB' => $list($maadiB, $u['landlord'], 'Spacious 3-bedroom family flat in Maadi', '13000', RentalListingStatus::Published, extra: ['deposit_amount' => '13000']),
            'nasrC' => $list($nasrC, $u['landlord'], 'Furnished studio near Ain Shams', '5500', RentalListingStatus::Published, audience: 'student', extra: ['included_utilities' => ['electricity', 'water', 'internet']]),
            'nasrD' => $list($nasrD, $u['landlord'], 'Cozy studio in Nasr City (draft)', '5200', RentalListingStatus::Draft),
            'saleApt' => $list($saleApt, $u['landlord'], '3-bedroom apartment for sale in Nasr City', '2750000', RentalListingStatus::Published, 'sale', extra: ['price_negotiable' => true, 'payment_method' => 'both', 'installment_details' => '30% down payment, the rest over 3 years.']),
            'room' => $list($shared, $u['landlord2'], 'Private rooms in Dokki shared flat', '3500', RentalListingStatus::Published, audience: 'student'),
            'bed' => $list($bedFlat, $u['landlord2'], 'Beds for students in Dokki', '1500', RentalListingStatus::Published, audience: 'student'),
            'faiyum' => $list($faiyum, $u['landlord2'], 'Apartment next to Fayoum University', '4200', RentalListingStatus::Published, audience: 'student'),
            'villa' => $list($villa, $u['landlord2'], 'Standalone villa in Giza (pending review)', '6500000', RentalListingStatus::PendingReview, 'sale', extra: ['payment_method' => 'cash']),
            'shopRent' => $list($shop, $u['landlord2'], 'Street shop for rent in Dokki', '15000', RentalListingStatus::Published, audience: 'commercial', extra: ['deposit_amount' => '30000', 'min_duration_months' => 12]),
            'shopSale' => $list($shop, $u['landlord2'], 'Street shop for sale in Dokki', '3200000', RentalListingStatus::Published, 'sale', extra: ['price_negotiable' => false, 'payment_method' => 'cash']),
        ];
    }

    /**
     * @param  array<string, User>  $u
     * @param  array<string, RentalListing>  $l
     */
    private function activity(array $u, array $l): void
    {
        $landlord = $u['landlord'];
        $tenant = $u['tenant'];

        // Bookings in every state, mostly for the demo landlord/tenant pair.
        $pending = Booking::factory()->create(['rental_listing_id' => $l['maadiB']->id, 'tenant_id' => $tenant->id, 'message' => 'Hello, I would like to move in next month.', 'desired_move_in' => now()->addMonth()->toDateString()]);
        $accepted = Booking::factory()->create([
            'rental_listing_id' => $l['nasrC']->id, 'tenant_id' => $u['tenant2']->id, 'status' => BookingStatus::Accepted,
            'responded_by' => $landlord->id, 'responded_at' => now()->subDay(), 'response_note' => 'Welcome! Let us arrange the contract.',
        ]);
        Booking::factory()->create([
            'rental_listing_id' => $l['faiyum']->id, 'tenant_id' => $tenant->id, 'status' => BookingStatus::Rejected,
            'responded_by' => $u['landlord2']->id, 'responded_at' => now()->subDays(3), 'response_note' => 'Already reserved.',
        ]);
        Booking::factory()->create([
            'rental_listing_id' => $l['room']->id, 'rentable_type' => 'room', 'rentable_id' => $this->firstRoomId($l['room']), 'tenant_id' => $u['tenant3']->id,
            'status' => BookingStatus::Cancelled, 'cancelled_by' => $u['tenant3']->id, 'cancelled_at' => now()->subDays(2), 'cancel_reason_code' => 'changed_mind',
        ]);

        // An active rental (completed booking) with payments.
        $completed = Booking::factory()->create([
            'rental_listing_id' => $l['maadiA']->id, 'tenant_id' => $tenant->id, 'status' => BookingStatus::Completed,
            'responded_by' => $landlord->id, 'responded_at' => now()->subMonths(3), 'completed_by' => $landlord->id, 'completed_at' => now()->subMonths(3),
        ]);
        $rental = Rental::factory()->create([
            'booking_id' => $completed->id, 'status' => RentalStatus::Active, 'start_date' => now()->subMonthsNoOverflow(2)->startOfMonth()->toDateString(),
            'end_date' => now()->addMonthsNoOverflow(4)->endOfMonth()->toDateString(), 'price_amount' => '9500', 'deposit_amount' => '9500', 'activated_at' => now()->subMonths(2),
        ]);
        // No-overflow month math: on the 29th–31st, subMonths() can land in the current month and repeat a period.
        $month = fn (int $monthsAgo) => now()->subMonthsNoOverflow($monthsAgo)->startOfMonth();
        $payment = fn (int $monthsAgo, RentPaymentStatus $status, array $extra = []) => RentPayment::factory()->create([
            'rental_id' => $rental->id, 'amount' => '9500', 'status' => $status,
            'period_start' => $month($monthsAgo)->toDateString(),
            'period_end' => $month($monthsAgo)->endOfMonth()->toDateString(),
            'due_date' => $month($monthsAgo)->toDateString(),
        ] + $extra);
        $payment(2, RentPaymentStatus::Paid, ['paid_at' => $month(2)->addDays(2), 'method' => 'bank', 'reported_by' => $tenant->id, 'reported_at' => $month(2)->addDays(2), 'confirmed_by' => $landlord->id, 'confirmed_at' => $month(2)->addDays(3)]);
        $payment(1, RentPaymentStatus::Overdue, ['overdue_at' => now()->subDays(10)]);
        $payment(0, RentPaymentStatus::PendingConfirmation, ['method' => 'cash', 'reported_by' => $tenant->id, 'reported_at' => now()->subDay()]);

        // A second rental that has already ended, for history views.
        $endedBooking = Booking::factory()->create([
            'rental_listing_id' => $l['room']->id, 'rentable_type' => 'room', 'rentable_id' => $this->firstRoomId($l['room']), 'tenant_id' => $u['tenant4']->id,
            'status' => BookingStatus::Completed, 'completed_by' => $u['landlord2']->id, 'completed_at' => now()->subYear(),
        ]);
        Rental::factory()->create([
            'booking_id' => $endedBooking->id, 'rentable_type' => 'room', 'status' => RentalStatus::Ended, 'start_date' => now()->subYear()->toDateString(),
            'end_date' => now()->subMonths(6)->toDateString(), 'price_amount' => '3800', 'ended_at' => now()->subMonths(6),
        ]);

        // Viewing appointments.
        ViewingAppointment::factory()->create(['rental_listing_id' => $l['maadiB']->id, 'tenant_id' => $tenant->id, 'proposed_by' => $tenant->id, 'status' => AppointmentStatus::Proposed, 'starts_at' => now()->addDays(2)->setTime(16, 0), 'ends_at' => now()->addDays(2)->setTime(17, 0), 'timezone' => 'Africa/Cairo', 'note' => 'Can we see the apartment after classes?']);
        ViewingAppointment::factory()->create(['rental_listing_id' => $l['nasrC']->id, 'tenant_id' => $u['tenant2']->id, 'booking_id' => $accepted->id, 'proposed_by' => $landlord->id, 'status' => AppointmentStatus::Confirmed, 'confirmed_at' => now(), 'starts_at' => now()->addDays(4)->setTime(12, 0), 'ends_at' => now()->addDays(4)->setTime(13, 0), 'timezone' => 'Africa/Cairo']);
        ViewingAppointment::factory()->create(['rental_listing_id' => $l['maadiA']->id, 'tenant_id' => $tenant->id, 'booking_id' => $completed->id, 'proposed_by' => $tenant->id, 'status' => AppointmentStatus::Completed, 'completed_at' => now()->subMonths(3), 'starts_at' => now()->subMonths(3)->subDays(5), 'ends_at' => now()->subMonths(3)->subDays(5)->addHour(), 'timezone' => 'Africa/Cairo']);

        // Favorites.
        foreach (['maadiB', 'nasrC', 'faiyum'] as $key) {
            Favorite::factory()->create(['user_id' => $tenant->id, 'rental_listing_id' => $l[$key]->id]);
        }
        Favorite::factory()->create(['user_id' => $u['tenant2']->id, 'rental_listing_id' => $l['maadiA']->id]);

        // Conversations through the real service (participants, read pointers, last_message_at).
        $chat = app(ConversationService::class);
        [$c1] = $chat->open($tenant, $l['maadiB']->id, 'Hi! Is the 3-bedroom flat still available from next month?');
        $chat->send($c1, $landlord, 'Yes, it is. You are welcome to book a viewing.');
        $chat->send($c1, $landlord, 'Utilities are not included in the rent.');
        [$c2] = $chat->open($u['tenant2'], $l['nasrC']->id, 'Hello, can I get a discount for a 12-month stay?');
        $chat->send($c2, $landlord, 'I can offer 5% for a 12-month contract.');
        $chat->markRead($c2, $u['tenant2']);
        [$c3] = $chat->open($tenant, $l['room']->id, 'Is the Dokki room female-only?');
        $chat->send($c3, $u['landlord2'], 'It is mixed, but the other roommates are students.');

        // Database notifications (Phase 5 channel) so the notification pages are not empty.
        $notifier = app(Notifier::class);
        $notifier->send($landlord, 'booking.requested', 'New booking request', 'Demo Tenant requested Spacious 3-bedroom flat in Maadi.', ['booking_id' => $pending->id]);
        $notifier->send($landlord, 'payment.reported', 'Payment reported', 'A rent payment is waiting for your confirmation.', ['rental_id' => $rental->id]);
        $notifier->send($tenant, 'viewing.proposed', 'Viewing proposed', 'Your viewing request was sent to the owner.', []);
        $notifier->send($tenant, 'payment.overdue', 'Rent overdue', 'Your rent for last month is overdue.', ['rental_id' => $rental->id]);
        $notifier->send($u['tenant2'], 'booking.accepted', 'Booking accepted', 'Your booking request was accepted.', ['booking_id' => $accepted->id]);
    }

    /**
     * Stage R R5 demo: demo payment methods; the demo landlord on Premium and landlord2 on Business (both activated
     * by an approved request); landlord2 also has a pending renewal request with a tiny PDF receipt.
     */
    private function subscriptions(array $u): void
    {
        (new PlanSeeder)->run();
        Setting::query()->firstOrCreate(['key' => 'subscription.payment_methods'], ['value' => [
            ['key' => 'instapay', 'label_en' => 'InstaPay', 'label_ar' => 'إنستاباي', 'account' => 'makanza@instapay (demo)'],
            ['key' => 'vodafone_cash', 'label_en' => 'Vodafone Cash', 'label_ar' => 'فودافون كاش', 'account' => '01000000000 (demo)'],
        ]]);
        $plans = Plan::query()->get()->keyBy('key');
        $finance = User::query()->where('email', 'finance@makanza.local')->first();
        $disk = (string) config('filesystems.private_disk', 'private');
        $request = function (User $user, Plan $plan, string $kind, string $status, int $daysAgo) use ($disk, $finance): SubscriptionRequest {
            $contents = "%PDF-1.4\n% MAKANZA demo receipt\n";
            $path = 'subscription-receipts/'.$user->id.'/'.Str::uuid().'.pdf';
            Storage::disk($disk)->put($path, $contents);
            $row = new SubscriptionRequest(['payment_method' => 'instapay', 'payment_reference' => 'DEMO-'.$user->id.'-'.$daysAgo]);
            $row->forceFill([
                'user_id' => $user->id, 'plan_id' => $plan->id, 'kind' => $kind, 'amount' => $plan->price_amount, 'currency_code' => $plan->currency_code,
                'disk' => $disk, 'path' => $path, 'original_name' => 'receipt.pdf', 'mime_type' => 'application/pdf',
                'size_bytes' => strlen($contents), 'sha256' => hash('sha256', $contents), 'status' => $status,
                'reviewed_by' => $status === 'approved' ? $finance?->id : null, 'reviewed_at' => $status === 'approved' ? now()->subDays($daysAgo) : null,
                'created_at' => now()->subDays($daysAgo), 'updated_at' => now()->subDays($daysAgo),
            ])->save();

            return $row;
        };
        foreach ([[$u['landlord'], 'premium', 5], [$u['landlord2'], 'business', 27]] as [$user, $key, $daysAgo]) {
            $approved = $request($user, $plans[$key], 'new', 'approved', $daysAgo);
            $subscription = new Subscription(['user_id' => $user->id, 'plan_id' => $plans[$key]->id, 'starts_at' => now()->subDays($daysAgo), 'ends_at' => now()->subDays($daysAgo)->addDays(30)]);
            $subscription->forceFill(['status' => 'active', 'activated_by_request_id' => $approved->id])->save();
            $approved->forceFill(['subscription_id' => $subscription->id])->save();
        }
        $request($u['landlord2'], $plans['business'], 'renewal', 'pending', 1);

        // Stage R R6 demo: plan priority on every listing; one credit spent on a public listing (D94, D95).
        $priority = app(ListingPriority::class);
        $priority->syncOwner($u['landlord']);
        $priority->syncOwner($u['landlord2']);
        // The credit goes to the advertiser's first listing that is public (published and still available).
        $public = app(ListingSearch::class)->query()->where('created_by', $u['landlord']->id)->reorder()->orderBy('id')->first();
        if ($public !== null) {
            app(ListingFeatureService::class)->useCredit($public, $u['landlord']);
        }

        // Stage R R7 demo: 30 days of view counts on the advertisers' published listings (D96).
        $published = RentalListing::query()->whereIn('created_by', [$u['landlord']->id, $u['landlord2']->id])
            ->where('status', 'published')->orderBy('id')->pluck('id');
        $rows = [];
        foreach ($published as $index => $listingId) {
            for ($day = 29; $day >= 0; $day--) {
                $rows[] = ['listing_id' => $listingId, 'date' => now()->subDays($day)->toDateString(), 'views' => (($listingId * 7 + $day * 3 + $index) % 11) + 1];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('listing_daily_stats')->insertOrIgnore($chunk);
        }
    }

    private function firstRoomId(RentalListing $listing): int
    {
        return (int) Room::query()->where('unit_id', $listing->unit_id)->orderBy('id')->value('id');
    }
}
