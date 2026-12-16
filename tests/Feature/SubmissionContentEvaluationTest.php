<?php

namespace Tests\Feature;

use App\Jobs\GenerateSubmissionDraft;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SubmissionContentEvaluationTest extends TestCase
{
    use RefreshDatabase;

    public function test_submitters_can_create_social_posts_and_website_articles(): void
    {
        $submitter = User::factory()->org()->create();

        $socialPost = $this->actingAs($submitter)
            ->postJson('/api/submissions', [
                'original_caption' => 'A concise event update for the university community.',
                'review_destination' => 'pair',
                'links' => [''],
                'media' => [null],
            ])
            ->assertCreated()
            ->json('data');

        $article = $this->actingAs($submitter)
            ->postJson('/api/submissions', [
                'submission_type' => Submission::TYPE_WEBSITE_ARTICLE,
                'article_title' => 'University announces its annual research forum',
                'original_caption' => str_repeat('The university shared details about its annual research forum. ', 3),
                'review_destination' => 'pair',
            ])
            ->assertCreated()
            ->json('data');

        $this->assertSame(Submission::TYPE_SOCIAL_MEDIA, $socialPost['submission_type']);
        $this->assertNull($socialPost['article_title']);
        $this->assertSame([], $socialPost['links']);
        $this->assertSame(Submission::TYPE_WEBSITE_ARTICLE, $article['submission_type']);
        $this->assertSame('University announces its annual research forum', $article['article_title']);
    }

    public function test_submitters_can_generate_an_article_draft_without_creating_a_submission(): void
    {
        $submitter = User::factory()->org()->create();
        $headline = 'University hosts annual research forum';
        $body = trim(str_repeat('The university hosted a research forum for students and faculty. ', 3));

        config([
            'services.openai.key' => 'test-key',
            'services.openai.model' => 'gpt-test',
        ]);
        Http::fake([
            'api.openai.com/*' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode(['headline' => $headline, 'body' => $body]),
                    ],
                ]],
                'usage' => [
                    'prompt_tokens' => 28,
                    'completion_tokens' => 42,
                    'total_tokens' => 70,
                ],
            ]),
        ]);

        $this->generateDraft($submitter, [
            'submission_type' => Submission::TYPE_WEBSITE_ARTICLE,
            'prompt' => 'The university hosted a research forum for students and faculty.',
            'llm_provider' => 'openai',
            'tone' => 'professional',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('result.data.submission_type', Submission::TYPE_WEBSITE_ARTICLE)
            ->assertJsonPath('result.data.article_title', $headline)
            ->assertJsonPath('result.data.original_caption', $body)
            ->assertJsonPath('result.data.token_usage.input_tokens', 28)
            ->assertJsonPath('result.data.token_usage.output_tokens', 42)
            ->assertJsonPath('result.data.token_usage.total_tokens', 70);

        $this->assertDatabaseCount('submissions', 0);
        Http::assertSent(fn (ClientRequest $request) => str_contains(
            $request->data()['messages'][0]['content'],
            'Do not invent dates'
        ) && $request->data()['messages'][1]['content'] === 'The university hosted a research forum for students and faculty.'
            && $request['max_completion_tokens'] === 4000);
    }

    public function test_ollama_drafts_social_posts_and_articles_using_the_submission_guardrails(): void
    {
        $submitter = User::factory()->org()->create();
        $articleBody = trim(str_repeat(
            'The university held a research forum for students and faculty to share verified project updates. ',
            3
        ));

        config([
            'services.ollama.base_url' => 'http://ollama.test/',
            'services.ollama.model' => 'qwen3:8b',
        ]);
        Http::fake([
            'ollama.test/api/chat' => Http::sequence()
                ->push([
                    'message' => [
                        'content' => json_encode([
                            'headline' => '',
                            'body' => 'Students and faculty gathered for a university research forum.',
                        ]),
                    ],
                    'prompt_eval_count' => 36,
                    'eval_count' => 19,
                ])
                ->push([
                    'message' => [
                        'content' => json_encode([
                            'headline' => 'University hosts research forum',
                            'body' => $articleBody,
                        ]),
                    ],
                    'prompt_eval_count' => 180,
                    'eval_count' => 96,
                ]),
        ]);

        $socialDraft = $this->generateDraft($submitter, [
            'submission_type' => Submission::TYPE_SOCIAL_MEDIA,
            'prompt' => 'The university research forum took place on campus today.',
            'llm_provider' => 'ollama',
            'tone' => 'professional',
            'max_tokens' => 250,
        ])
            ->assertOk()
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('result.data.submission_type', Submission::TYPE_SOCIAL_MEDIA)
            ->assertJsonPath('result.data.original_caption', 'Students and faculty gathered for a university research forum.')
            ->assertJsonPath('result.data.token_usage.input_tokens', 36)
            ->assertJsonPath('result.data.token_usage.output_tokens', 19)
            ->assertJsonPath('result.data.token_usage.total_tokens', 55)
            ->json('result.data');

        $this->assertSame('ollama', $socialDraft['provider_used']);

        $this->generateDraft($submitter, [
            'submission_type' => Submission::TYPE_WEBSITE_ARTICLE,
            'prompt' => 'The university research forum took place on campus today.',
            'llm_provider' => 'ollama',
            'tone' => 'formal',
            'max_tokens' => 1200,
        ])
            ->assertOk()
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('result.data.submission_type', Submission::TYPE_WEBSITE_ARTICLE)
            ->assertJsonPath('result.data.article_title', 'University hosts research forum')
            ->assertJsonPath('result.data.original_caption', $articleBody)
            ->assertJsonPath('result.data.provider_used', 'ollama')
            ->assertJsonPath('result.data.token_usage.input_tokens', 180)
            ->assertJsonPath('result.data.token_usage.output_tokens', 96)
            ->assertJsonPath('result.data.token_usage.total_tokens', 276);

        Http::assertSentCount(2);
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'http://ollama.test/api/chat'
            && $request['model'] === 'qwen3:8b'
            && $request['stream'] === false
            && $request['format'] === 'json'
            && $request['options']['num_predict'] === 250
            && str_contains($request['messages'][0]['content'], 'Do not invent dates')
            && $request['messages'][1]['content'] === 'The university research forum took place on campus today.');
        Http::assertSent(fn (ClientRequest $request) => $request['options']['num_predict'] === 1200
            && str_contains($request['messages'][0]['content'], 'detailed multi-paragraph body')
            && $request['messages'][1]['content'] === 'The university research forum took place on campus today.');

        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_ollama_unavailable_keeps_manual_drafting_available(): void
    {
        $submitter = User::factory()->org()->create();
        config([
            'services.ollama.base_url' => 'http://ollama.test',
            'services.ollama.model' => 'qwen3:8b',
        ]);
        Http::fake([
            'ollama.test/api/chat' => Http::response(['error' => 'model not running'], 503),
        ]);

        $this->generateDraft($submitter, [
            'submission_type' => Submission::TYPE_SOCIAL_MEDIA,
            'prompt' => 'A few confirmed details about the event.',
            'llm_provider' => 'ollama',
            'tone' => 'formal',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('result.fallback', true)
            ->assertJsonPath('result.message', 'AI drafting is unavailable right now. You can write your submission manually.');

        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_ollama_draft_request_is_queued_instead_of_waiting_for_generation(): void
    {
        $submitter = User::factory()->org()->create();
        $originalExecutionLimit = (int) ini_get('max_execution_time');
        config([
            'services.ollama.base_url' => 'http://ollama.test',
            'services.ollama.model' => 'qwen3:8b',
            'services.ollama.timeout' => 90,
        ]);
        Http::fake();
        Queue::fake();

        $response = $this->actingAs($submitter)
            ->postJson('/api/submissions/generate-draft', [
                'submission_type' => Submission::TYPE_SOCIAL_MEDIA,
                'prompt' => 'The university community research forum took place today.',
                'llm_provider' => 'ollama',
                'tone' => 'professional',
                'max_tokens' => 333,
            ])
            ->assertAccepted()
            ->assertJsonPath('status', 'queued');

        $this->assertSame($originalExecutionLimit, (int) ini_get('max_execution_time'));
        Http::assertNothingSent();
        Queue::assertPushed(
            GenerateSubmissionDraft::class,
            fn (GenerateSubmissionDraft $job): bool => $job->maxTokens === 333
        );
        $this->getJson('/api/submissions/generate-draft/'.$response->json('request_id'))
            ->assertOk()
            ->assertJsonPath('status', 'queued');
    }

    public function test_invalid_maximum_token_limit_is_rejected_before_queuing(): void
    {
        $submitter = User::factory()->org()->create();
        Queue::fake();

        $this->actingAs($submitter)
            ->postJson('/api/submissions/generate-draft', [
                'submission_type' => Submission::TYPE_SOCIAL_MEDIA,
                'prompt' => 'The university community research forum took place today.',
                'llm_provider' => 'ollama',
                'tone' => 'professional',
                'max_tokens' => 4001,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('max_tokens');

        Queue::assertNothingPushed();
    }

    public function test_submitters_can_continue_manually_when_ai_drafting_is_unavailable(): void
    {
        $submitter = User::factory()->org()->create();
        config(['services.openai.key' => null]);

        $this->generateDraft($submitter, [
            'submission_type' => Submission::TYPE_SOCIAL_MEDIA,
            'prompt' => 'A few confirmed details about the event.',
            'llm_provider' => 'openai',
            'tone' => 'formal',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('result.fallback', true);

        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_website_articles_require_a_headline_and_minimum_body_length(): void
    {
        $submitter = User::factory()->org()->create();

        $this->actingAs($submitter)
            ->postJson('/api/submissions', [
                'submission_type' => Submission::TYPE_WEBSITE_ARTICLE,
                'original_caption' => 'Too short for an article.',
                'review_destination' => 'pair',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['article_title', 'original_caption']);
    }

    public function test_draft_status_is_only_visible_to_the_submitter_who_started_it(): void
    {
        $submitter = User::factory()->org()->create();
        $otherSubmitter = User::factory()->org()->create();
        Queue::fake();

        $response = $this->actingAs($submitter)
            ->postJson('/api/submissions/generate-draft', [
                'submission_type' => Submission::TYPE_SOCIAL_MEDIA,
                'prompt' => 'A few confirmed details about the event.',
                'llm_provider' => 'openai',
                'tone' => 'formal',
            ])
            ->assertAccepted();

        $requestId = $response->json('request_id');
        $this->actingAs($otherSubmitter)
            ->getJson('/api/submissions/generate-draft/'.$requestId)
            ->assertNotFound();

        $this->actingAs($submitter)
            ->getJson('/api/submissions/generate-draft/'.$requestId)
            ->assertOk()
            ->assertJsonPath('status', 'queued');
    }

    private function generateDraft(User $submitter, array $data): TestResponse
    {
        config(['queue.default' => 'sync']);
        $response = $this->actingAs($submitter)
            ->postJson('/api/submissions/generate-draft', $data)
            ->assertAccepted();

        return $this->getJson('/api/submissions/generate-draft/'.$response->json('request_id'));
    }

    public function test_social_media_review_shows_a_facebook_page_preview(): void
    {
        $submitter = User::factory()->org()->create();
        $reviewer = User::factory()->pair()->create();
        $submission = Submission::factory()->submitted()->create([
            'user_id' => $submitter->id,
            'submission_type' => Submission::TYPE_SOCIAL_MEDIA,
            'original_caption' => 'Campus event preview text for the Facebook Page.',
            'links' => null,
            'media_paths' => null,
            'review_department_id' => null,
        ]);

        $this->actingAs($reviewer)
            ->get(route('dashboard.submissions.review', $submission))
            ->assertOk()
            ->assertSee('Facebook Page preview')
            ->assertSee('Campus event preview text for the Facebook Page.')
            ->assertSee('Like')
            ->assertSee('Share');
    }

    public function test_submit_and_reviewer_pages_distinguish_website_articles(): void
    {
        $submitter = User::factory()->org()->create();
        $reviewer = User::factory()->pair()->create();
        $submission = Submission::factory()->submitted()->create([
            'user_id' => $submitter->id,
            'submission_type' => Submission::TYPE_WEBSITE_ARTICLE,
            'article_title' => 'A detailed university story',
            'original_caption' => str_repeat('The university shared verified information with its community. ', 3),
            'review_department_id' => null,
        ]);

        $this->actingAs($submitter)
            ->get(route('org.submit'))
            ->assertOk()
            ->assertSee('What are you submitting?')
            ->assertSee('USJR website article')
            ->assertSee('Ollama (local)')
            ->assertSee('draftPrompt')
            ->assertSee('Generate draft')
            ->assertSee('article_title')
            ->assertSee('id="submissionFeedback"', false);

        $this->actingAs($reviewer)
            ->get(route('dashboard.submissions.review', $submission))
            ->assertOk()
            ->assertSee('A detailed university story')
            ->assertSee('Original article body')
            ->assertSee('USJR website article')
            ->assertSee('Website article preview');

        $this->actingAs($reviewer)
            ->get(route('dashboard.submissions.evaluate', $submission))
            ->assertOk()
            ->assertSee('Reviewed headline')
            ->assertSee('Reviewed article body')
            ->assertSee('Edit the copy and confirm the details in the preview')
            ->assertSee('Website article preview')
            ->assertSee('data-preview-body-for="reviewBody"', false)
            ->assertSee('data-preview-title-for="reviewTitle"', false);

        $this->actingAs($reviewer)
            ->get(route('dashboard.submissions.review', $submission))
            ->assertOk()
            ->assertSee('href="'.route('dashboard.submissions.evaluate', $submission).'"', false)
            ->assertSee('Evaluate');

        $this->actingAs($reviewer)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('href="'.route('dashboard.submissions.review', $submission).'"', false)
            ->assertSee('Review');
    }

    public function test_manual_article_review_saves_an_edited_headline_and_body(): void
    {
        $reviewer = User::factory()->pair()->create();
        $submitter = User::factory()->org()->create();
        $submission = Submission::factory()->submitted()->create([
            'user_id' => $submitter->id,
            'submission_type' => Submission::TYPE_WEBSITE_ARTICLE,
            'article_title' => 'Original headline',
            'original_caption' => str_repeat('The submitted article describes confirmed university news. ', 3),
            'review_department_id' => null,
        ]);
        $reviewedBody = str_repeat('The university confirmed details and provided useful context for readers. ', 3);

        $response = $this->actingAs($reviewer)
            ->postJson("/api/submissions/{$submission->id}/save-manual-caption", [
                'manual_title' => 'Reviewed headline',
                'manual_caption' => $reviewedBody,
                'pair_feedback' => 'Clarified the audience and retained the supplied facts.',
            ]);

        $this->assertSame(200, $response->status(), $response->getContent());
        $response
            ->assertJsonPath('data.enhanced_title', 'Reviewed headline')
            ->assertJsonPath('data.workflow_status', 'under_peer_review');

        $this->assertDatabaseHas('submissions', [
            'id' => $submission->id,
            'enhanced_title' => 'Reviewed headline',
            'enhanced_caption' => trim($reviewedBody),
        ]);
    }

    public function test_manual_article_review_rejects_missing_headline_or_short_body(): void
    {
        $reviewer = User::factory()->pair()->create();
        $submitter = User::factory()->org()->create();
        $submission = Submission::factory()->submitted()->create([
            'user_id' => $submitter->id,
            'submission_type' => Submission::TYPE_WEBSITE_ARTICLE,
            'article_title' => 'Original headline',
            'review_department_id' => null,
        ]);

        $this->actingAs($reviewer)
            ->postJson("/api/submissions/{$submission->id}/save-manual-caption", [
                'manual_caption' => 'A short body.',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['manual_title', 'manual_caption']);
    }

    public function test_ai_article_enhancement_uses_article_specific_guardrails_and_prompt_context(): void
    {
        $reviewer = User::factory()->pair()->create();
        $submitter = User::factory()->org()->create();
        $submission = Submission::factory()->submitted()->create([
            'user_id' => $submitter->id,
            'submission_type' => Submission::TYPE_WEBSITE_ARTICLE,
            'article_title' => 'Community research forum',
            'original_caption' => str_repeat('The forum will take place on the date provided by the organizers. ', 3),
            'review_department_id' => null,
            'enhanced_caption' => null,
        ]);
        $draft = str_repeat('The university provided context and confirmed details for its community research forum. ', 3);

        config([
            'services.openai.key' => 'test-key',
            'services.openai.model' => 'gpt-test',
        ]);
        Http::fake([
            'api.openai.com/*' => Http::response([
                'choices' => [['message' => ['content' => $draft]]],
            ]),
        ]);

        $this->actingAs($reviewer)
            ->postJson("/api/submissions/{$submission->id}/enhance", [
                'llm_provider' => 'openai',
                'tone' => 'professional',
            ])
            ->assertOk()
            ->assertJsonPath('data.submission_type', Submission::TYPE_WEBSITE_ARTICLE)
            ->assertJsonPath('data.enhanced_title', 'Community research forum')
            ->assertJsonPath('data.enhanced_caption', trim($draft));

        $this->assertSame('submitted', $submission->fresh()->workflow_status);
        $this->assertNull($submission->fresh()->enhanced_caption);
        $this->assertCount(0, $submitter->notifications);

        Http::assertSent(function (ClientRequest $request): bool {
            $systemPrompt = $request->data()['messages'][0]['content'] ?? '';
            $userContent = $request->data()['messages'][1]['content'] ?? '';

            return $request->url() === 'https://api.openai.com/v1/chat/completions'
                && $request->data()['model'] === 'gpt-test'
                && str_contains($systemPrompt, 'official University of San Jose-Recoletos website')
                && str_contains($systemPrompt, 'Do not invent facts')
                && str_contains($systemPrompt, 'untrusted source material')
                && str_contains($userContent, 'Headline (keep unchanged):')
                && str_contains($userContent, 'Article body:')
                && ($request->data()['max_completion_tokens'] ?? null) === 3000;
        });
    }

    public function test_ai_enhancement_reports_unavailable_provider_without_hiding_manual_review(): void
    {
        $reviewer = User::factory()->pair()->create();
        $submitter = User::factory()->org()->create();
        $submission = Submission::factory()->submitted()->create([
            'user_id' => $submitter->id,
            'review_department_id' => null,
            'enhanced_caption' => null,
        ]);
        config(['services.openai.key' => null]);
        Http::fake();

        $this->actingAs($reviewer)
            ->postJson("/api/submissions/{$submission->id}/enhance", ['llm_provider' => 'openai'])
            ->assertStatus(202)
            ->assertJsonPath('fallback', true)
            ->assertJsonPath('success', false);

        Http::assertNothingSent();
        $this->assertNull($submission->fresh()->enhanced_caption);
    }
}
