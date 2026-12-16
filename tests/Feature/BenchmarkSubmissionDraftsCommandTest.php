<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BenchmarkSubmissionDraftsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_benchmark_reports_ollama_usage_for_each_type_and_limit_without_printing_drafts(): void
    {
        config([
            'services.ollama.base_url' => 'http://ollama.test',
            'services.ollama.model' => 'qwen3:8b',
        ]);

        $socialDraft = json_encode([
            'headline' => '',
            'body' => 'Students and faculty shared research updates at the university forum.',
        ]);
        $articleDraft = json_encode([
            'headline' => 'University hosts research forum',
            'body' => 'The university research office hosted a campus research forum on December 10, 2026. Students and faculty presented ongoing projects and shared updates with attendees.',
        ]);
        $sequence = Http::sequence();
        foreach ([$socialDraft, $articleDraft, $socialDraft, $articleDraft, $socialDraft, $articleDraft, $socialDraft, $articleDraft] as $content) {
            $sequence->push([
                'message' => ['content' => $content],
                'prompt_eval_count' => 17,
                'eval_count' => 42,
                'done_reason' => 'stop',
            ]);
        }
        Http::fake(['ollama.test/api/chat' => $sequence]);

        $this->assertSame(0, Artisan::call('ai:benchmark-drafts'));

        $output = Artisan::output();
        $this->assertStringContainsString('qwen3:8b', $output);
        $this->assertStringContainsString('Social media', $output);
        $this->assertStringContainsString('Website article', $output);
        $this->assertStringContainsString('Prompt tokens', $output);
        $this->assertStringContainsString('Output tokens', $output);
        $this->assertStringContainsString('17', $output);
        $this->assertStringContainsString('42', $output);
        $this->assertStringContainsString('Usable', $output);
        $this->assertStringContainsString('does not assess factual accuracy', $output);
        $this->assertStringNotContainsString('Students and faculty shared research updates', $output);

        Http::assertSentCount(8);
        foreach ([50, 100, 900, 4000] as $limit) {
            Http::assertSent(fn (ClientRequest $request): bool =>
                $request->url() === 'http://ollama.test/api/chat'
                && $request['options']['num_predict'] === $limit
                && $request['stream'] === false
                && $request['format'] === 'json'
            );
        }
    }

    public function test_benchmark_marks_invalid_or_unusable_output_without_exposing_its_text(): void
    {
        config([
            'services.ollama.base_url' => 'http://ollama.test',
            'services.ollama.model' => 'qwen3:8b',
        ]);
        Http::fake([
            'ollama.test/api/chat' => Http::sequence()
                ->push([
                    'message' => ['content' => 'private generated text that is not JSON'],
                    'prompt_eval_count' => 10,
                    'eval_count' => 8,
                    'done_reason' => 'length',
                ])
                ->push([
                    'message' => ['content' => json_encode([
                        'headline' => '',
                        'body' => 'A valid social draft.',
                    ])],
                    'prompt_eval_count' => 10,
                    'eval_count' => 8,
                    'done_reason' => 'stop',
                ]),
        ]);

        $this->assertSame(0, Artisan::call('ai:benchmark-drafts', ['--limits' => '50']));

        $output = Artisan::output();
        $this->assertStringContainsString('length', $output);
        $this->assertStringContainsString('JSON', $output);
        $this->assertStringContainsString('Usable', $output);
        $this->assertStringNotContainsString('private generated text', $output);
        Http::assertSentCount(2);
    }

    public function test_benchmark_rejects_invalid_limits_without_calling_ollama(): void
    {
        config([
            'services.ollama.base_url' => 'http://ollama.test',
            'services.ollama.model' => 'qwen3:8b',
        ]);
        Http::fake();

        $this->assertSame(1, Artisan::call('ai:benchmark-drafts', ['--limits' => '50,0,900']));
        $this->assertStringContainsString('from 1 to 12000', Artisan::output());
        Http::assertNothingSent();
    }
}
