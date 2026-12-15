<?php

namespace Tests\Feature;

use App\Models\Submission;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubmissionRevisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_submitter_can_edit_and_resubmit_a_revised_social_post(): void
    {
        $submitter = User::factory()->org()->create();
        $pair = User::factory()->pair()->create();
        $submission = Submission::factory()->create([
            'user_id' => $submitter->id,
            'workflow_status' => 'revised',
            'status' => 'under_review',
            'original_caption' => 'Original caption requiring more details.',
            'enhanced_caption' => 'A stale review draft that should be cleared.',
            'enhanced_title' => 'A stale title',
            'enhanced_by' => $pair->id,
            'enhanced_at' => now()->subMinute(),
            'org_review_notes' => 'Please add the confirmed time and venue.',
        ]);

        $this->actingAs($submitter)
            ->postJson(route('api.submissions.revision', $submission), [
                'original_caption' => 'Updated caption with the confirmed time and venue included.',
            ])
            ->assertOk()
            ->assertJsonPath('data.workflow_status', 'under_peer_review');

        $submission->refresh();
        $this->assertSame('under_peer_review', $submission->workflow_status);
        $this->assertSame('under_review', $submission->status);
        $this->assertSame('Updated caption with the confirmed time and venue included.', $submission->original_caption);
        $this->assertNull($submission->enhanced_caption);
        $this->assertNull($submission->enhanced_title);
        $this->assertNull($submission->enhanced_by);
        $this->assertNull($submission->enhanced_at);
        $this->assertSame('Please add the confirmed time and venue.', $submission->org_review_notes);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $pair->id,
            'notifiable_type' => User::class,
        ]);
    }

    public function test_submitter_cannot_edit_another_users_revised_submission(): void
    {
        $submitter = User::factory()->org()->create();
        $otherSubmitter = User::factory()->org()->create();
        $submission = Submission::factory()->create([
            'user_id' => $otherSubmitter->id,
            'workflow_status' => 'revised',
        ]);

        $this->actingAs($submitter)
            ->postJson(route('api.submissions.revision', $submission), [
                'original_caption' => 'Trying to edit someone else submission.',
            ])
            ->assertNotFound();

        $this->assertSame($submission->original_caption, $submission->fresh()->original_caption);
    }

    public function test_department_account_can_resubmit_its_own_revised_post(): void
    {
        $department = Department::factory()->create();
        $submitter = User::factory()->department()->create([
            'department_id' => $department->id,
        ]);
        $submission = Submission::factory()->create([
            'user_id' => $submitter->id,
            'review_department_id' => null,
            'workflow_status' => 'revised',
        ]);

        $this->actingAs($submitter)
            ->postJson(route('api.submissions.revision', $submission), [
                'original_caption' => 'Updated department announcement with the requested additional details.',
            ])
            ->assertOk()
            ->assertJsonPath('data.workflow_status', 'under_peer_review');
    }

    public function test_submitter_cannot_edit_a_submission_unless_it_is_revised(): void
    {
        $submitter = User::factory()->org()->create();
        $submission = Submission::factory()->submitted()->create([
            'user_id' => $submitter->id,
        ]);

        $this->actingAs($submitter)
            ->postJson(route('api.submissions.revision', $submission), [
                'original_caption' => 'Trying to edit before reviewer requested a revision.',
            ])
            ->assertForbidden();

        $this->assertSame('submitted', $submission->fresh()->workflow_status);
    }

    public function test_article_revision_requires_and_updates_its_headline(): void
    {
        $submitter = User::factory()->org()->create();
        $submission = Submission::factory()->websiteArticle()->create([
            'user_id' => $submitter->id,
            'workflow_status' => 'revised',
        ]);

        $this->actingAs($submitter)
            ->postJson(route('api.submissions.revision', $submission), [
                'article_title' => '',
                'original_caption' => str_repeat('Updated article body with reviewer-requested details. ', 3),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('article_title');

        $this->actingAs($submitter)
            ->postJson(route('api.submissions.revision', $submission), [
                'article_title' => 'Updated article headline',
                'original_caption' => str_repeat('Updated article body with reviewer-requested details. ', 3),
            ])
            ->assertOk()
            ->assertJsonPath('data.workflow_status', 'under_peer_review');

        $this->assertSame('Updated article headline', $submission->fresh()->article_title);
    }

    public function test_revision_editor_is_shown_only_to_submitter_on_revised_submission(): void
    {
        $submitter = User::factory()->org()->create();
        $submission = Submission::factory()->create([
            'user_id' => $submitter->id,
            'workflow_status' => 'revised',
            'org_review_notes' => 'Please clarify the event location.',
        ]);

        $this->actingAs($submitter)
            ->get(route('org.submissions.review', $submission))
            ->assertOk()
            ->assertSee('submitterRevisionForm', false)
            ->assertSee('Please clarify the event location.')
            ->assertSee('Save and resubmit')
            ->assertDontSee('Evaluate &amp; edit', false);

        $pair = User::factory()->pair()->create();
        $this->actingAs($pair)
            ->get(route('dashboard.submissions.review', $submission))
            ->assertOk()
            ->assertDontSee('submitterRevisionForm', false);
    }
}
