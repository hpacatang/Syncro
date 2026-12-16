<?php

namespace Tests\Feature;

use App\Models\AIKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AIKeyManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_submitter_can_save_and_remove_an_encrypted_provider_key(): void
    {
        $user = User::factory()->org()->create();
        $apiKey = 'personal-openai-key-for-test';

        $this->actingAs($user)
            ->post(route('ai.store'), [
                'provider' => 'openai',
                'api_key' => $apiKey,
            ])
            ->assertRedirect();

        $stored = AIKey::query()->where('user_id', $user->id)->where('provider', 'openai')->firstOrFail();
        $this->assertSame($apiKey, $stored->api_key);
        $this->assertNotSame($apiKey, $stored->getRawOriginal('api_key'));
        $this->assertStringNotContainsString($apiKey, json_encode($stored->toArray()));

        $this->actingAs($user)
            ->get(route('dashboard.ai-settings'))
            ->assertOk()
            ->assertSee('Personal key saved')
            ->assertDontSee($apiKey);

        $this->actingAs($user)
            ->delete(route('ai.remove', 'openai'))
            ->assertRedirect();

        $this->assertDatabaseMissing('ai_api_keys', [
            'user_id' => $user->id,
            'provider' => 'openai',
        ]);
    }

    public function test_queued_draft_uses_the_authenticated_users_key_not_the_application_key(): void
    {
        $user = User::factory()->org()->create();
        AIKey::query()->create([
            'user_id' => $user->id,
            'provider' => 'openai',
            'api_key' => 'personal-openai-key',
        ]);
        config([
            'queue.default' => 'sync',
            'services.openai.key' => 'application-openai-key',
            'services.openai.model' => 'gpt-test',
        ]);
        Http::fake([
            'api.openai.com/*' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'headline' => '',
                            'body' => 'A concise draft for the campus community.',
                        ]),
                    ],
                ]],
            ]),
        ]);

        $this->actingAs($user)
            ->postJson('/api/submissions/generate-draft', [
                'submission_type' => 'social_media',
                'prompt' => 'The university held a research forum today.',
                'llm_provider' => 'openai',
                'tone' => 'professional',
            ])
            ->assertAccepted()
            ->assertJsonPath('status', 'queued');

        Http::assertSent(fn (ClientRequest $request): bool =>
            $request->hasHeader('Authorization', 'Bearer personal-openai-key')
        );
        Http::assertNotSent(fn (ClientRequest $request): bool =>
            $request->hasHeader('Authorization', 'Bearer application-openai-key')
        );
    }

    public function test_key_status_api_never_returns_the_saved_secret(): void
    {
        $user = User::factory()->org()->create();
        $apiKey = 'secret-api-key-never-return-this';

        $this->actingAs($user)
            ->postJson('/api/api-keys', [
                'provider' => 'gemini',
                'api_key' => $apiKey,
            ])
            ->assertCreated()
            ->assertJsonPath('configured', true)
            ->assertJsonMissing(['api_key' => $apiKey]);

        $this->actingAs($user)
            ->getJson('/api/api-keys/gemini')
            ->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonMissing(['api_key' => $apiKey]);

        $this->actingAs($user)
            ->getJson('/api/api-keys')
            ->assertOk()
            ->assertJsonPath('providers.gemini', true)
            ->assertJsonMissing(['api_key' => $apiKey]);
    }

    public function test_invalid_key_form_does_not_flash_secret_input_back_to_the_session(): void
    {
        $user = User::factory()->org()->create();

        $this->actingAs($user)
            ->from(route('dashboard.ai-settings'))
            ->post(route('ai.store'), [
                'provider' => 'unsupported-provider',
                'api_key' => 'secret-input-that-must-not-be-flashed',
            ])
            ->assertRedirect(route('dashboard.ai-settings'))
            ->assertSessionHasErrors('provider');

        $this->assertArrayNotHasKey('api_key', session()->get('_old_input', []));
    }

    public function test_users_cannot_view_another_users_saved_provider_status(): void
    {
        $owner = User::factory()->org()->create();
        $otherUser = User::factory()->org()->create();
        AIKey::query()->create([
            'user_id' => $owner->id,
            'provider' => 'deepseek',
            'api_key' => 'owner-only-key',
        ]);
        config(['services.deepseek.key' => null]);

        $this->actingAs($otherUser)
            ->getJson('/api/api-keys/deepseek')
            ->assertOk()
            ->assertJsonPath('configured', false);
    }
}
