<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Media;
use App\Models\Submission;
use App\Models\User;
use App\Support\SubmissionMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaGalleryAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_org_can_view_only_its_own_submission_media(): void
    {
        $org = User::factory()->org()->create();
        $otherOrg = User::factory()->org()->create();
        $this->createSubmissionMedia($org, 'own-photo.jpg');
        $this->createSubmissionMedia($otherOrg, 'other-photo.jpg');

        $this->actingAs($org)
            ->get(route('staff.media-gallery'))
            ->assertOk()
            ->assertViewHas('assets', fn ($assets) => $assets->pluck('name')->all() === ['own-photo.jpg'])
            ->assertSee('Media gallery');
    }

    public function test_org_with_no_uploads_sees_empty_state_even_when_other_orgs_have_media(): void
    {
        $org = User::factory()->org()->create();
        $otherOrg = User::factory()->org()->create();
        $this->createSubmissionMedia($otherOrg, 'other-photo.jpg');

        $this->actingAs($org)
            ->get(route('staff.media-gallery'))
            ->assertOk()
            ->assertSee('No uploaded assets found.')
            ->assertDontSee('other-photo.jpg');
    }

    public function test_department_account_can_view_its_own_and_its_students_media_only(): void
    {
        $department = Department::factory()->create();
        $otherDepartment = Department::factory()->create();
        $departmentAccount = User::factory()->department()->create([
            'department_id' => $department->id,
        ]);
        $student = User::factory()->org()->create(['department_id' => $department->id]);
        $otherStudent = User::factory()->org()->create(['department_id' => $otherDepartment->id]);

        $this->createSubmissionMedia($departmentAccount, 'department-photo.jpg');
        $this->createSubmissionMedia($student, 'student-photo.jpg');
        $this->createSubmissionMedia($otherStudent, 'other-department-photo.jpg');

        $this->actingAs($departmentAccount)
            ->get(route('staff.media-gallery'))
            ->assertOk()
            ->assertViewHas('assets', function ($assets): bool {
                return $assets->pluck('name')->sort()->values()->all() === [
                    'department-photo.jpg',
                    'student-photo.jpg',
                ];
            });
    }

    public function test_pair_and_admin_can_view_all_submission_media(): void
    {
        $firstOrg = User::factory()->org()->create();
        $secondOrg = User::factory()->org()->create();
        $this->createSubmissionMedia($firstOrg, 'first-photo.jpg');
        $this->createSubmissionMedia($secondOrg, 'second-photo.jpg');

        foreach ([
            User::factory()->pair()->create(),
            User::factory()->admin()->create(),
        ] as $staffUser) {
            $this->actingAs($staffUser)
                ->get(route('staff.media-gallery'))
                ->assertOk()
                ->assertViewHas('assets', fn ($assets) => $assets->count() === 2);
        }
    }

    public function test_org_cannot_view_another_orgs_media_by_requesting_its_file_url(): void
    {
        Storage::fake('public');
        config(['filesystems.disks.supabase.key' => null]);

        $org = User::factory()->org()->create();
        $otherOrg = User::factory()->org()->create();
        $ownMedia = $this->createSubmissionMedia($org, 'own-photo.jpg');
        $otherMedia = $this->createSubmissionMedia($otherOrg, 'other-photo.jpg');
        Storage::disk('public')->put($ownMedia->path, 'own image');
        Storage::disk('public')->put($otherMedia->path, 'other image');

        $this->actingAs($org)
            ->get(SubmissionMedia::url($ownMedia->path))
            ->assertOk();

        $this->get(SubmissionMedia::url($otherMedia->path))
            ->assertNotFound();
    }

    private function createSubmissionMedia(User $user, string $fileName): Media
    {
        $submission = Submission::factory()->submitted()->create([
            'user_id' => $user->id,
        ]);

        return Media::factory()
            ->submissionAttachment($submission)
            ->create([
                'path' => 'submissions/media/'.$fileName,
                'original_name' => $fileName,
            ]);
    }
}
