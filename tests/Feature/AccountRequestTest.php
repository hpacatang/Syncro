<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_creates_a_pending_account_that_cannot_sign_in(): void
    {
        Storage::fake('local');
        config(['filesystems.disks.supabase.key' => null]);
        $department = $this->createDepartment();

        $this->post(route('store'), [
            'name' => 'new-student',
            'profile_name' => 'Engineering Student Council',
            'email' => 'new-student@example.test',
            'department_id' => $department->id,
            'verification_document' => UploadedFile::fake()->image('study-load.jpg'),
            'password' => 'password123',
            'password2' => 'password123',
        ])->assertRedirect(route('login'))
            ->assertSessionHas('info');

        $user = User::where('name', 'new-student')->firstOrFail();
        $this->assertSame('pending', $user->account_status);
        $this->assertSame('org', $user->role);
        $this->assertSame('Engineering Student Council', $user->profile_name);
        $this->assertSame('local', $user->verification_document_disk);
        $this->assertStringStartsWith('registration/', $user->verification_document_path);
        Storage::disk('local')->assertExists($user->verification_document_path);

        $this->post(route('authenticate'), [
            'name' => $user->name,
            'password' => 'password123',
        ])->assertRedirect()
            ->assertSessionHasErrors('name');

        $this->assertGuest();
    }

    public function test_registration_stores_verification_image_in_supabase_registration_folder(): void
    {
        Storage::fake('supabase');
        config(['filesystems.disks.supabase.key' => 'test-storage-key']);
        $department = $this->createDepartment();

        $this->post(route('store'), [
            'name' => 'supabase-student',
            'profile_name' => 'Student Organization',
            'email' => 'supabase-student@example.test',
            'department_id' => $department->id,
            'verification_document' => UploadedFile::fake()->image('study-load.png'),
            'password' => 'password123',
            'password2' => 'password123',
        ])->assertRedirect(route('login'));

        $user = User::where('name', 'supabase-student')->firstOrFail();
        $this->assertSame('supabase', $user->verification_document_disk);
        $this->assertStringStartsWith('registration/', $user->verification_document_path);
        Storage::disk('supabase')->assertExists($user->verification_document_path);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('account-requests.verification-document', $user))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_admin_can_approve_a_pending_request_and_the_user_can_sign_in(): void
    {
        $user = User::factory()->create([
            'role' => 'org',
            'account_status' => 'pending',
        ]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('account-requests.index'))
            ->assertOk()
            ->assertSee('accountRequestBadge', false)
            ->assertSee($user->name);

        $this->actingAs($admin)
            ->post(route('account-requests.approve', $user))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('approved', $user->fresh()->account_status);

        $this->post(route('authenticate'), [
            'name' => $user->name,
            'password' => 'password',
        ])->assertRedirect(route('org.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_admin_sidebar_badge_counts_pending_requests_and_request_table_shows_account_type(): void
    {
        $department = $this->createDepartment();
        $pending = User::factory()->org()->create([
            'account_status' => 'pending',
            'department_id' => $department->id,
        ]);
        User::factory()->org()->create(['account_status' => 'approved']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->getJson(route('account-requests.pending-count'))
            ->assertOk()
            ->assertExactJson(['count' => 1]);

        $this->actingAs($admin)
            ->get(route('account-requests.index'))
            ->assertOk()
            ->assertSee($pending->displayName())
            ->assertSee('ACCOUNT TYPE')
            ->assertSee('Student')
            ->assertSee('School of Engineering');
    }

    public function test_admin_can_view_pending_account_verification_image_privately(): void
    {
        Storage::fake('local');
        $documentPath = UploadedFile::fake()
            ->image('study-load.png')
            ->store('account-verification', 'local');
        $pending = User::factory()->org()->create([
            'account_status' => 'pending',
            'verification_document_path' => $documentPath,
        ]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('account-requests.index'))
            ->assertOk()
            ->assertSee(route('account-requests.verification-document', $pending), false)
            ->assertSee('Preview image')
            ->assertSee('id="verificationPreviewModal"', false)
            ->assertSee('data-verification-url', false)
            ->assertDontSee('src="'.route('account-requests.verification-document', $pending).'"', false);

        $this->actingAs($admin)
            ->get(route('account-requests.verification-document', $pending))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'inline; filename='.basename($documentPath))
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $pending->update(['account_status' => 'approved']);
        $this->actingAs($admin)
            ->get(route('account-requests.verification-document', $pending))
            ->assertNotFound();

        $submitter = User::factory()->org()->create();
        $this->actingAs($submitter)
            ->get(route('account-requests.verification-document', $pending))
            ->assertRedirect(route('org.dashboard'));
    }

    public function test_registration_requires_a_supported_school_verification_image(): void
    {
        $department = $this->createDepartment();

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Organization / display name')
            ->assertDontSee('Your name')
            ->assertSee('Proof of school affiliation')
            ->assertSee('enctype="multipart/form-data"', false);

        $this->from(route('register'))
            ->post(route('store'), [
                'name' => 'new-student',
                'profile_name' => 'Student Organization',
                'email' => 'new-student@example.test',
                'department_id' => $department->id,
                'password' => 'password123',
                'password2' => 'password123',
            ])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors('verification_document');

        $this->assertDatabaseMissing('users', ['name' => 'new-student']);
    }

    public function test_login_uses_the_users_home_page_instead_of_a_stale_notifications_json_url(): void
    {
        $user = User::factory()->org()->create();

        $this->withSession([
            'url.intended' => route('notifications.recent'),
        ])->post(route('authenticate'), [
            'name' => $user->name,
            'password' => 'password',
        ])->assertRedirect(route('org.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_notifications_poll_redirected_to_login_does_not_redirect_back_to_json_after_login(): void
    {
        $user = User::factory()->org()->create();

        $this->get(route('notifications.recent'))
            ->assertRedirect(route('login'));

        $this->post(route('authenticate'), [
            'name' => $user->name,
            'password' => 'password',
        ])->assertRedirect(route('org.dashboard'));
    }

    public function test_admin_can_reject_a_pending_request(): void
    {
        $user = User::factory()->create([
            'role' => 'org',
            'account_status' => 'pending',
        ]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('account-requests.reject', $user))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('rejected', $user->fresh()->account_status);
    }

    public function test_non_admin_cannot_review_account_requests(): void
    {
        $user = User::factory()->org()->create();

        $this->actingAs($user)
            ->get(route('account-requests.index'))
            ->assertRedirect(route('org.dashboard'));

        $this->actingAs($user)
            ->get(route('account-requests.pending-count'))
            ->assertRedirect(route('org.dashboard'));
    }

    private function createDepartment(): Department
    {
        return Department::create([
            'department_name' => 'School of Engineering',
            'department_short_name' => 'SOE',
        ]);
    }
}
