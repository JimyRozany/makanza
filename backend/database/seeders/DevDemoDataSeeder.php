<?php

namespace Database\Seeders;

use App\Enums\AppointmentStatus;
use App\Enums\BookingStatus;
use App\Enums\CommissionStatus;
use App\Enums\LandlordVerificationStatus;
use App\Enums\PropertyApprovalStatus;
use App\Enums\RefundStatus;
use App\Enums\RentalListingStatus;
use App\Enums\RentalMode;
use App\Enums\RentalStatus;
use App\Enums\RentPaymentStatus;
use App\Enums\UserStatus;
use App\Models\Bed;
use App\Models\Booking;
use App\Models\Commission;
use App\Models\Currency;
use App\Models\Faculty;
use App\Models\Favorite;
use App\Models\LandlordProfile;
use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyImage;
use App\Models\PropertyType;
use App\Models\PropertyUnit;
use App\Models\Refund;
use App\Models\Rental;
use App\Models\RentalListing;
use App\Models\RentPayment;
use App\Models\Room;
use App\Models\StudentProfile;
use App\Models\University;
use App\Models\User;
use App\Models\ViewingAppointment;
use App\Services\ConversationService;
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
     * @param  array<string, User>  $u
     * @return array<string, RentalListing>
     */
    private function properties(array $u): array
    {
        $type = fn (string $key): int => (int) PropertyType::query()->where('key', $key)->value('id');
        $loc = fn (string $slug): int => (int) Location::query()->where('slug', $slug)->value('id');

        $make = function (User $owner, string $typeKey, string $locSlug, string $title, float $lat, float $lng, PropertyApprovalStatus $approval = PropertyApprovalStatus::Approved) use ($type, $loc): Property {
            return Property::factory()->ownedBy($owner)->create([
                'property_type_id' => $type($typeKey), 'location_id' => $loc($locSlug), 'title' => $title,
                'description' => "$title — close to universities, transport and shops.", 'address_line' => fake()->streetAddress(),
                'latitude' => $lat, 'longitude' => $lng, 'approval_status' => $approval,
            ]);
        };
        $unit = fn (Property $p, string $name, int $beds, RentalMode $mode = RentalMode::WholeUnit, string $furnishing = 'furnished'): PropertyUnit => PropertyUnit::factory()->create([
            'property_id' => $p->id, 'name' => $name, 'bedrooms' => $beds, 'bathrooms' => 1, 'area_sqm' => 40 + $beds * 20,
            'floor' => random_int(1, 6), 'rental_mode' => $mode, 'max_occupants' => max(1, $beds * 2),
        ]);
        $list = function (PropertyUnit $unit, User $owner, string $title, string $price, RentalListingStatus $status, string $rentableType = 'unit', ?int $rentableId = null, ?string $deposit = null) {
            return RentalListing::factory()->create([
                'unit_id' => $unit->id, 'rentable_type' => $rentableType, 'rentable_id' => $rentableId ?? $unit->id,
                'created_by' => $owner->id, 'title' => $title, 'slug' => Str::slug($title).'-'.Str::lower(Str::random(6)),
                'description' => "$title. Utilities negotiable, students welcome.", 'price_amount' => $price, 'deposit_amount' => $deposit,
                'currency_code' => 'EGP', 'rental_period' => 'monthly', 'status' => $status,
                'available_from' => now()->toDateString(),
                'submitted_at' => $status === RentalListingStatus::Draft ? null : now(),
                'published_at' => $status === RentalListingStatus::Published || $status === RentalListingStatus::Paused ? now() : null,
            ]);
        };

        $maadi = $make($u['landlord'], 'apartment', 'maadi', 'Maadi Student Apartments', 29.9602, 31.2569);
        $nasr = $make($u['landlord'], 'studio', 'nasr-city', 'Nasr City Studios', 30.0561, 31.3301);
        $dokki = $make($u['landlord2'], 'apartment', 'dokki', 'Dokki Shared Flats', 30.0384, 31.2118);
        $faiyum = $make($u['landlord2'], 'apartment', 'faiyum', 'Faiyum University Residence', 29.3084, 30.8428);
        $pending = $make($u['landlord2'], 'studio', 'maadi', 'Maadi New Studio (awaiting approval)', 29.9650, 31.2600, PropertyApprovalStatus::Pending);

        $unitA = $unit($maadi, 'Apartment A', 2);
        $unitB = $unit($maadi, 'Apartment B', 3);
        $unitC = $unit($nasr, 'Studio 1', 0);
        $unitD = $unit($nasr, 'Studio 2', 0);
        $shared = $unit($dokki, 'Shared flat 1', 3, RentalMode::PerRoom);
        $bedFlat = $unit($dokki, 'Bed flat 1', 2, RentalMode::PerBed);
        $unitF = $unit($faiyum, 'Residence 1', 2);
        $unitP = $unit($pending, 'Studio P1', 0);

        $roomA = Room::factory()->create(['unit_id' => $shared->id, 'name' => 'Room A', 'capacity' => 2]);
        Room::factory()->create(['unit_id' => $shared->id, 'name' => 'Room B', 'capacity' => 1]);
        $bedRoom = Room::factory()->create(['unit_id' => $bedFlat->id, 'name' => 'Bedroom 1', 'capacity' => 3]);
        $beds = collect(['Bed 1', 'Bed 2', 'Bed 3'])->map(fn (string $label) => Bed::factory()->create(['room_id' => $bedRoom->id, 'label' => $label]));

        return [
            'maadiA' => $list($unitA, $u['landlord'], 'Bright 2-bedroom apartment in Maadi', '9500', RentalListingStatus::Published, deposit: '9500'),
            'maadiB' => $list($unitB, $u['landlord'], 'Spacious 3-bedroom flat in Maadi', '13000', RentalListingStatus::Published, deposit: '13000'),
            'nasrC' => $list($unitC, $u['landlord'], 'Furnished studio near Ain Shams', '5500', RentalListingStatus::Published),
            'nasrD' => $list($unitD, $u['landlord'], 'Cozy studio in Nasr City (draft)', '5200', RentalListingStatus::Draft),
            'room' => $list($shared, $u['landlord2'], 'Private room in Dokki shared flat', '3800', RentalListingStatus::Published, 'room', $roomA->id),
            'bed' => $list($bedFlat, $u['landlord2'], 'Bed in shared room, Dokki', '1600', RentalListingStatus::Published, 'bed', $beds[0]->id),
            'faiyum' => $list($unitF, $u['landlord2'], 'Apartment next to Fayoum University', '4200', RentalListingStatus::Published),
            'pendingListing' => $list($unitP, $u['landlord2'], 'New Maadi studio (pending review)', '6000', RentalListingStatus::PendingReview),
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
            'rental_listing_id' => $l['room']->id, 'rentable_type' => 'room', 'rentable_id' => $l['room']->rentable_id, 'tenant_id' => $u['tenant3']->id,
            'status' => BookingStatus::Cancelled, 'cancelled_by' => $u['tenant3']->id, 'cancelled_at' => now()->subDays(2), 'cancel_reason_code' => 'changed_mind',
        ]);

        // An active rental (completed booking) with payments, commission and a refund request.
        $completed = Booking::factory()->create([
            'rental_listing_id' => $l['maadiA']->id, 'tenant_id' => $tenant->id, 'status' => BookingStatus::Completed,
            'responded_by' => $landlord->id, 'responded_at' => now()->subMonths(3), 'completed_by' => $landlord->id, 'completed_at' => now()->subMonths(3),
        ]);
        $rental = Rental::factory()->create([
            'booking_id' => $completed->id, 'status' => RentalStatus::Active, 'start_date' => now()->subMonths(2)->startOfMonth()->toDateString(),
            'end_date' => now()->addMonths(4)->endOfMonth()->toDateString(), 'price_amount' => '9500', 'deposit_amount' => '9500', 'activated_at' => now()->subMonths(2),
        ]);
        $payment = fn (int $monthsAgo, RentPaymentStatus $status, array $extra = []) => RentPayment::factory()->create([
            'rental_id' => $rental->id, 'amount' => '9500', 'status' => $status,
            'period_start' => now()->subMonths($monthsAgo)->startOfMonth()->toDateString(),
            'period_end' => now()->subMonths($monthsAgo)->endOfMonth()->toDateString(),
            'due_date' => now()->subMonths($monthsAgo)->startOfMonth()->toDateString(),
        ] + $extra);
        $paid = $payment(2, RentPaymentStatus::Paid, ['paid_at' => now()->subMonths(2)->addDays(2), 'method' => 'bank', 'reported_by' => $tenant->id, 'reported_at' => now()->subMonths(2)->addDays(2), 'confirmed_by' => $landlord->id, 'confirmed_at' => now()->subMonths(2)->addDays(3)]);
        $payment(1, RentPaymentStatus::Overdue, ['overdue_at' => now()->subDays(10)]);
        $payment(0, RentPaymentStatus::PendingConfirmation, ['method' => 'cash', 'reported_by' => $tenant->id, 'reported_at' => now()->subDay()]);
        Commission::factory()->create(['rental_id' => $rental->id, 'status' => CommissionStatus::Due]);
        Refund::factory()->create(['rent_payment_id' => $paid->id, 'amount' => '1000', 'reason' => 'Partial refund for a maintenance outage.', 'status' => RefundStatus::Requested]);

        // A second rental that has already ended, for history views.
        $endedBooking = Booking::factory()->create([
            'rental_listing_id' => $l['room']->id, 'rentable_type' => 'room', 'rentable_id' => $l['room']->rentable_id, 'tenant_id' => $u['tenant4']->id,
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
}
