<?php

namespace App\Http\Controllers;

use App\Models\AIKey;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AIKeyController extends Controller
{
    private const PROVIDERS = ['openai', 'gemini', 'deepseek'];

    public function create(Request $request): View
    {
        return view('AI.ai-settings', [
            'configuredProviders' => $this->configuredProvidersFor($request->user()),
            'savedProviders' => $request->user()->aiKeys()->pluck('provider')->all(),
        ]);
    }

    public function configuredProvidersFor(User $user): array
    {
        $savedProviders = $user->aiKeys()
            ->whereIn('provider', self::PROVIDERS)
            ->pluck('provider')
            ->all();

        return [
            'openai' => in_array('openai', $savedProviders, true) || filled(config('services.openai.key')),
            'gemini' => in_array('gemini', $savedProviders, true) || filled(config('services.gemini.key')),
            'deepseek' => in_array('deepseek', $savedProviders, true) || filled(config('services.deepseek.key')),
            'ollama' => filled(config('services.ollama.model')) && filled(config('services.ollama.base_url')),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['providers' => $this->configuredProvidersFor($request->user())]);
    }

    public function show(Request $request, string $provider): JsonResponse
    {
        abort_unless(in_array($provider, self::PROVIDERS, true), 404);

        return response()->json([
            'provider' => $provider,
            'configured' => $request->user()->aiKeys()->where('provider', $provider)->exists()
                || filled(config("services.{$provider}.key")),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $this->validatedKey($request, [
            'provider' => ['required', Rule::in(self::PROVIDERS)],
        ]);

        $this->saveKey($request->user(), $validated['provider'], $validated['api_key']);

        if ($request->expectsJson()) {
            return response()->json([
                'provider' => $validated['provider'],
                'configured' => true,
                'message' => 'API key saved.',
            ], 201);
        }

        return back()->with('success', ucfirst($validated['provider']).' API key saved.');
    }

    public function update(Request $request, string $provider): JsonResponse
    {
        abort_unless(in_array($provider, self::PROVIDERS, true), 404);
        $validated = $this->validatedKey($request);

        $this->saveKey($request->user(), $provider, $validated['api_key']);

        return response()->json([
            'provider' => $provider,
            'configured' => true,
            'message' => 'API key saved.',
        ]);
    }

    public function destroy(Request $request, string $provider): JsonResponse
    {
        abort_unless(in_array($provider, self::PROVIDERS, true), 404);

        $request->user()->aiKeys()->where('provider', $provider)->delete();

        return response()->json([
            'provider' => $provider,
            'configured' => filled(config("services.{$provider}.key")),
            'message' => 'Saved API key removed.',
        ]);
    }

    public function remove(Request $request, string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, self::PROVIDERS, true), 404);

        $request->user()->aiKeys()->where('provider', $provider)->delete();

        return back()->with('success', ucfirst($provider).' API key removed.');
    }

    private function validatedKey(Request $request, array $rules = []): array
    {
        $rules['api_key'] = ['required', 'string', 'max:4096'];
        $input = $request->all();
        if (isset($input['api_key']) && is_string($input['api_key'])) {
            $input['api_key'] = trim($input['api_key']);
        }
        $validator = Validator::make($input, $rules);
        $request->replace($request->except('api_key'));

        return $validator->validate();
    }

    private function saveKey(User $user, string $provider, string $apiKey): void
    {
        $user->aiKeys()->updateOrCreate(
            ['provider' => $provider],
            ['api_key' => $apiKey]
        );
    }
}
