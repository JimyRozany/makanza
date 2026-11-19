<?php

use App\Models\Faculty;
use App\Models\Setting;
use App\Models\University;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->student = userWithRole('tenant');
    $this->university = University::query()->create(['name' => 'Cairo University', 'slug' => 'cairo-university', 'is_active' => true]);
    $this->faculty = Faculty::query()->create(['university_id' => $this->university->id, 'name' => 'Engineering', 'slug' => 'engineering', 'is_active' => true]);
    Sanctum::actingAs($this->student);
});

test('student can read and update a private profile and see it in me', function () {
    Setting::query()->create(['key' => 'student_profile.required_fields', 'value' => ['university_id', 'faculty_id', 'student_number']]);

    $this->getJson('/api/v1/tenant/student-profile')->assertOk()->assertJsonPath('data', null);
    $this->putJson('/api/v1/tenant/student-profile', [
        'university_id' => $this->university->id,
        'faculty_id' => $this->faculty->id,
        'student_number' => 'C-1024',
        'year_of_study' => 2,
        'verification_status' => 'verified',
        'verified_at' => now()->toIso8601String(),
    ])->assertOk()
        ->assertJsonPath('data.student_number', 'C-1024')
        ->assertJsonPath('data.university.name', 'Cairo University')
        ->assertJsonPath('data.is_complete', true)
        ->assertJsonPath('data.verification_status', 'unverified');

    $this->getJson('/api/v1/me')->assertOk()
        ->assertJsonPath('data.student_profile.student_number', 'C-1024')
        ->assertJsonPath('data.student_profile.verification_status', 'unverified');
    expect($this->student->studentProfile->verified_at)->toBeNull();
});

test('student profile validates faculty ownership and unique university student numbers', function () {
    $otherUniversity = University::query()->create(['name' => 'Other University', 'slug' => 'other-university']);
    $otherFaculty = $otherUniversity->faculties()->create(['name' => 'Medicine', 'slug' => 'medicine']);

    $this->putJson('/api/v1/tenant/student-profile', [
        'university_id' => $this->university->id,
        'faculty_id' => $otherFaculty->id,
        'student_number' => 'DUP-1',
    ])->assertUnprocessable()->assertJsonValidationErrors('faculty_id');

    $otherStudent = userWithRole('tenant');
    $otherStudent->studentProfile()->create(['university_id' => $this->university->id, 'student_number' => 'DUP-1']);
    $this->putJson('/api/v1/tenant/student-profile', [
        'university_id' => $this->university->id,
        'student_number' => 'DUP-1',
    ])->assertUnprocessable()->assertJsonValidationErrors('student_number');
});

test('student profile completeness follows the configured fields and cannot be read by owners', function () {
    Setting::query()->create(['key' => 'student_profile.required_fields', 'value' => ['university_id', 'faculty_id', 'year_of_study']]);
    $this->putJson('/api/v1/tenant/student-profile', ['university_id' => $this->university->id])
        ->assertOk()->assertJsonPath('data.is_complete', false);

    $this->putJson('/api/v1/tenant/student-profile', [
        'faculty_id' => $this->faculty->id,
        'year_of_study' => 1,
    ])->assertOk()->assertJsonPath('data.is_complete', true);

    Sanctum::actingAs(userWithRole('landlord'));
    $this->getJson('/api/v1/tenant/student-profile')->assertForbidden();
    $this->getJson('/api/v1/me')->assertOk()->assertJsonMissingPath('data.student_profile');
});

test('student profile allows existing inactive university assignments but blocks a new inactive assignment', function () {
    $this->student->studentProfile()->create(['university_id' => $this->university->id, 'student_number' => 'OLD-1']);
    $this->university->update(['is_active' => false]);

    $this->putJson('/api/v1/tenant/student-profile', ['student_number' => 'OLD-2'])->assertOk();
    $newStudent = userWithRole('tenant');
    Sanctum::actingAs($newStudent);
    $this->putJson('/api/v1/tenant/student-profile', ['university_id' => $this->university->id])
        ->assertUnprocessable()->assertJsonValidationErrors('university_id');
});
