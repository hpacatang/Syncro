<?php

namespace App\Console\Commands;

use App\Models\Submission;
use App\Services\SubmissionDraftGenerator;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;
use RuntimeException;

class BenchmarkSubmissionDrafts extends Command
{
    protected $signature = 'ai:benchmark-drafts
                            {--limits=50,100,900,4000 : Comma-separated output token limits (1-12000)}
                            {--show-output : Print generated drafts after the metrics table}';

    protected $description = 'Compare Ollama draft token usage and structural validity at different output limits.';

    public function handle(SubmissionDraftGenerator $generator): int
    {
        $limits = $this->parseLimits((string) $this->option('limits'));
        if ($limits === null) {
            return self::FAILURE;
        }

        $model = (string) config('services.ollama.model');
        if (trim((string) config('services.ollama.base_url')) === '' || trim($model) === '') {
            $this->error('Configure OLLAMA_BASE_URL and OLLAMA_MODEL before running the benchmark.');

            return self::FAILURE;
        }

        set_time_limit(0);

        $samples = [
            [
                'label' => 'Social media',
                'type' => Submission::TYPE_SOCIAL_MEDIA,
                'prompt' => 'The university research office held a campus research forum on December 10, 2026. Students and faculty presented their ongoing projects. Use only these confirmed facts.',
            ],
            [
                'label' => 'Website article',
                'type' => Submission::TYPE_WEBSITE_ARTICLE,
                'prompt' => 'The university research office held a campus research forum on December 10, 2026. Students and faculty presented their ongoing projects. Use only these confirmed facts.',
            ],
        ];
        $rows = [];
        $drafts = [];
        $failed = false;

        foreach ($samples as $sample) {
            foreach ($limits as $limit) {
                $startedAt = microtime(true);

                try {
                    $result = $generator->benchmarkOllama(
                        $sample['prompt'],
                        $sample['type'],
                        'professional',
                        $limit
                    );
                    $draft = json_decode($result['content'], true);
                    $jsonValid = json_last_error() === JSON_ERROR_NONE && is_array($draft);
                    $body = $jsonValid && is_string($draft['body'] ?? null)
                        ? trim($draft['body'])
                        : '';
                    $headline = $jsonValid && is_string($draft['headline'] ?? null)
                        ? trim($draft['headline'])
                        : '';
                    $isArticle = $sample['type'] === Submission::TYPE_WEBSITE_ARTICLE;
                    $minimum = $isArticle ? Submission::WEBSITE_ARTICLE_CONTENT_MIN : 10;
                    $maximum = $isArticle
                        ? Submission::WEBSITE_ARTICLE_CONTENT_MAX
                        : Submission::SOCIAL_MEDIA_CONTENT_MAX;
                    $usable = Str::length($body) >= $minimum
                        && Str::length($body) <= $maximum
                        && (! $isArticle || ($headline !== '' && Str::length($headline) <= 255));
                    $doneReason = preg_replace('/[^A-Za-z0-9_-]/', '', $result['done_reason']) ?: 'unavailable';

                    $rows[] = [
                        $sample['label'],
                        $limit,
                        $result['prompt_tokens'] ?? 'unavailable',
                        $result['output_tokens'] ?? 'unavailable',
                        Str::length($body),
                        $jsonValid ? 'yes' : 'no',
                        $usable ? 'yes' : 'no',
                        $doneReason,
                        number_format((microtime(true) - $startedAt) * 1000).' ms',
                    ];

                    if ($this->option('show-output')) {
                        $drafts[] = [
                            'label' => $sample['label'],
                            'limit' => $limit,
                            'content' => $result['content'],
                        ];
                    }
                } catch (ConnectionException) {
                    $rows[] = $this->failedRow($sample['label'], $limit, 'connection error');
                    $this->error("Could not connect to Ollama for {$sample['label']} at limit {$limit}.");
                    $failed = true;
                } catch (RuntimeException $exception) {
                    $rows[] = $this->failedRow($sample['label'], $limit, 'request error');
                    $this->error("{$sample['label']} at limit {$limit}: {$exception->getMessage()}");
                    $failed = true;
                }
            }
        }

        $this->line('Configured Ollama model: '.$model);
        $this->table(
            ['Content type', 'Cap', 'Prompt tokens', 'Output tokens', 'Body chars', 'JSON', 'Usable', 'Stop reason', 'Elapsed'],
            $rows
        );

        if ($this->option('show-output')) {
            foreach ($drafts as $draft) {
                $this->newLine();
                $this->line("{$draft['label']} (cap {$draft['limit']}):");
                $this->line(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $draft['content']));
            }
        }

        $this->newLine();
        $this->line('Usable checks JSON shape and the app content-length rules only; it does not assess factual accuracy, tone, or overall quality.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function parseLimits(string $value): ?array
    {
        $parts = array_map('trim', explode(',', $value));
        if ($parts === [] || count($parts) > 8) {
            $this->error('Provide between 1 and 8 comma-separated limits.');

            return null;
        }

        $limits = [];
        foreach ($parts as $part) {
            if (! preg_match('/^[1-9][0-9]*$/', $part)) {
                $this->error('Each output limit must be a whole number from 1 to 12000.');

                return null;
            }

            $limit = (int) $part;
            if ($limit > 12000) {
                $this->error('Each output limit must be a whole number from 1 to 12000.');

                return null;
            }

            if (in_array($limit, $limits, true)) {
                $this->error('Output limits must not contain duplicates.');

                return null;
            }

            $limits[] = $limit;
        }

        return $limits;
    }

    private function failedRow(string $label, int $limit, string $status): array
    {
        return [$label, $limit, '—', '—', '—', $status, $status, '—', '—'];
    }
}
