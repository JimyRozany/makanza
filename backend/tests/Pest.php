<?php

use App\Enums\LandlordVerificationStatus;
use App\Enums\UserStatus;
use App\Models\LandlordProfile;
use App\Models\User;
use App\Models\VerificationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/*
|--------------------------------------------------------------------------
| Shared test helpers
|--------------------------------------------------------------------------
*/

/** Creates an active user with the given seeded role (requires RoleAndPermissionSeeder). */
function userWithRole(string $role): User
{
    $user = User::factory()->create(['status' => UserStatus::Active]);
    $user->assignRole($role);

    return $user;
}

/** Stage R D106: an advertiser (landlord role) whose identity is verified, so gated actions are allowed. */
function verifiedLandlord(): User
{
    $user = userWithRole('landlord');
    LandlordProfile::query()->create([
        'user_id' => $user->id,
        'display_name' => $user->name,
        'verification_status' => LandlordVerificationStatus::Verified,
    ]);

    return $user->load('landlordProfile');
}

/** D116: a seeker (tenant role) whose identity (national ID) is approved, so they may message owners, request viewings and book. */
function verifiedSeeker(): User
{
    $user = userWithRole('tenant');
    VerificationRequest::query()->create([
        'subject_type' => 'user', 'subject_id' => $user->id, 'type' => 'owner_identity',
        'status' => 'approved', 'submitted_by' => $user->id,
    ]);

    return $user;
}

/** Creates an admin-like user whose role holds ONLY the given permissions (tests granular admin roles). */
function staffWithPermissions(array $permissions): User
{
    $role = Role::firstOrCreate(['name' => 'catalog_staff_'.md5(implode(',', $permissions)), 'guard_name' => 'web']);
    $role->syncPermissions($permissions);
    $user = User::factory()->create(['status' => UserStatus::Active]);
    $user->assignRole($role);

    return $user;
}

/** Real image bytes generated with GD (jpg|png|webp). */
function imageBytes(int $width = 1200, int $height = 900, string $format = 'jpg'): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, 40, 120, 200));
    ob_start();
    match ($format) {
        'png' => imagepng($image),
        'webp' => imagewebp($image),
        default => imagejpeg($image),
    };

    return (string) ob_get_clean();
}

function fakeUpload(string $name, string $bytes): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $bytes);
}
