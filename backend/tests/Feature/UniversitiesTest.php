<?php

use App\Models\AuditLog;
use App\Models\Faculty;
use App\Models\Location;
use App\Models\University;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('public university and faculty catalogs are active-only, localized, and filtered', function () {
    $location = Location::factory()->create(['name' => 'Cairo']);
    $university = University::query()->create([
        'location_id' => $location->id,
        'name' => 'Cairo University',
        'name_translations' => ['ar' => 'جامعة القاهرة'],
        'slug' => 'cairo-university',
        'latitude' => '30.0277',
        'longitude' => '31.2089',
        'is_active' => true,
    ]);
    $faculty = $university->faculties()->create([
        'name' => 'Faculty of Engineering', 'name_translations' => ['ar' => 'كلية الهندسة'], 'slug' => 'engineering', 'is_active' => true,
    ]);
    $university->faculties()->create(['name' => 'Inactive Faculty', 'slug' => 'inactive-faculty', 'is_active' => false]);
    University::query()->create(['name' => 'Inactive University', 'slug' => 'inactive-university', 'is_active' => false]);

    $this->getJson('/api/v1/universities?filter[location_id]='.$location->id, ['Accept-Language' => 'ar'])
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'جامعة القاهرة');
    $this->getJson('/api/v1/universities/'.$university->id, ['Accept-Language' => 'ar'])
        ->assertOk()->assertJsonPath('data.name', 'جامعة القاهرة')->assertJsonPath('data.faculties.0.name', 'كلية الهندسة');
    $this->getJson('/api/v1/universities?filter[q]=Inactive')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/faculties')->assertUnprocessable()->assertJsonValidationErrors('filter.university_id');
    $this->getJson('/api/v1/faculties?filter[university_id]='.$university->id, ['Accept-Language' => 'ar'])
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'كلية الهندسة')->assertJsonPath('data.0.id', $faculty->id);
    $this->getJson('/api/v1/faculties?filter[university_id]='.University::where('is_active', false)->value('id'))
        ->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/universities/999999')->assertNotFound();
});

test('university and faculty catalog mutations require their permission and are audited', function () {
    $support = userWithRole('support_agent');
    Sanctum::actingAs($support);
    $this->getJson('/api/v1/admin/universities')->assertForbidden();

    $contentManager = userWithRole('content_manager');
    Sanctum::actingAs($contentManager);
    $location = Location::factory()->create();
    $universityId = $this->postJson('/api/v1/admin/universities', [
        'location_id' => $location->id,
        'name' => 'Alexandria University',
        'name_translations' => ['ar' => 'جامعة الإسكندرية'],
        'latitude' => 31.2001,
        'longitude' => 29.9187,
    ])->assertCreated()->assertJsonPath('data.slug', 'alexandria-university')
        ->assertJsonPath('data.is_active', true)->json('data.id');

    $facultyId = $this->postJson("/api/v1/admin/universities/{$universityId}/faculties", [
        'name' => 'Medicine',
        'name_translations' => ['ar' => 'الطب'],
    ])->assertCreated()->assertJsonPath('data.university_id', $universityId)
        ->assertJsonPath('data.slug', 'medicine')->json('data.id');

    $this->patchJson("/api/v1/admin/faculties/{$facultyId}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    $this->patchJson("/api/v1/admin/universities/{$universityId}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    $this->deleteJson("/api/v1/admin/universities/{$universityId}")->assertStatus(405);
    $this->postJson("/api/v1/admin/universities/{$universityId}/faculties", ['name' => 'Bad locale', 'name_translations' => ['fr' => 'Faculté']])
        ->assertUnprocessable()->assertJsonValidationErrors('name_translations');

    expect(University::findOrFail($universityId)->faculties()->count())->toBe(1)
        ->and(AuditLog::query()->whereIn('action', ['university.created', 'faculty.created', 'faculty.updated', 'university.updated'])->count())->toBe(4);
});

test('faculty identity remains attached to its university and slugs are unique per parent', function () {
    $admin = userWithRole('content_manager');
    Sanctum::actingAs($admin);
    $first = University::query()->create(['name' => 'One', 'slug' => 'one']);
    $second = University::query()->create(['name' => 'Two', 'slug' => 'two']);
    $firstFaculty = $first->faculties()->create(['name' => 'Arts', 'slug' => 'arts']);
    $second->faculties()->create(['name' => 'Arts', 'slug' => 'arts']);

    $this->postJson("/api/v1/admin/universities/{$first->id}/faculties", ['name' => 'Other Arts', 'slug' => 'arts'])
        ->assertUnprocessable()->assertJsonValidationErrors('slug');
    $this->patchJson("/api/v1/admin/faculties/{$firstFaculty->id}", ['university_id' => $second->id, 'name' => 'Updated Arts'])
        ->assertOk()->assertJsonPath('data.university_id', $first->id)->assertJsonPath('data.name', 'Updated Arts');
    expect(Faculty::findOrFail($firstFaculty->id)->university_id)->toBe($first->id);
});
