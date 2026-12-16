# Laravel Feature Coding Reference for Syncro

This is a hands-on reference for implementing a small feature during a timed coding test. It focuses on the places where data commonly gets lost:

```text
Blade view → browser request → route → controller validation → job → service → provider/database
```

The main debugging habit is to follow **one exact field name and value** through every boundary. A field named `max_tokens` in JavaScript does not automatically become a PHP variable, a job property, or an Ollama option. Each step must explicitly receive and pass it.

This guide contains reusable examples. Treat them as patterns to adapt to the requested behavior, not as instructions to paste every section into every feature. Before coding, inspect the current branch and nearby implementation because files and signatures can differ between branches.

## 1. Start with the requested behavior

Before typing code, write down:

1. What input or action does the user provide?
2. Which users/roles are allowed to do it?
3. What should the application save or return?
4. Is the work immediate or queued?
5. What must happen for invalid input or external-service failure?
6. Which existing test is closest?

Example requirement:

> A submitter can choose a maximum output-token budget for an AI draft. The server validates it, queues it, and sends it to the selected provider. Existing defaults and manual writing remain available.

Turn that into a flow before editing:

```text
Input in OrgSubmit.blade.php
  → POST /api/submissions/generate-draft JSON property max_tokens
  → SubmissionController validates and supplies a default
  → GenerateSubmissionDraft stores the value as a job property
  → Job passes the property into SubmissionDraftGenerator
  → Generator maps it to the selected provider's API field
  → Feature test asserts the provider request contains the requested value
```

## 2. Know which layer owns which responsibility

| Layer | Put this responsibility here | Syncro examples |
|---|---|---|
| Blade view | Render fields, labels, errors, and buttons | `resources/views/Submission/OrgSubmit.blade.php` |
| Browser JavaScript | Read user-entered values and send HTTP requests | The fetch code in `OrgSubmit.blade.php` |
| Route | Map URL + HTTP method to a controller action; apply middleware | `routes/web.php`, `routes/api.php` |
| Controller | Validate request, authorize, call domain work, return response | `app/Http/Controllers/SubmissionController.php` |
| Job | Run slow work asynchronously; carry only the data the worker needs | `app/Jobs/GenerateSubmissionDraft.php` |
| Service | Perform reusable business logic or external integration | `app/Services/SubmissionDraftGenerator.php` |
| Model | Define an entity, casts, relationships, and persistence behavior | `app/Models/Submission.php`, `app/Models/AIKey.php` |
| Migration | Define or evolve database structure | `database/migrations/` |
| Test | Prove behavior at request, persistence, queue, and integration boundaries | `tests/Feature/` |

### When to add a new class

- **New controller:** Add one when introducing a distinct HTTP resource or workflow that does not naturally belong in an existing controller. Avoid making a controller for every button.
- **New model:** Add one when data is a durable database entity with its own identity, relationships, or behavior. A temporary form field does not need a model.
- **New service:** Add one when business logic or an external integration is reusable, substantial, or would make a controller/job hard to understand. Reuse an existing service when it already owns the behavior.
- **New job:** Add one when the action is slow or should happen outside the web request, such as a model call or publishing operation.
- **New migration:** Add one whenever a persistent schema change is needed. A model does not create its own table.

Do not add a class just to pass one value from a controller to a service. Add the parameter to the existing call chain.

## 3. Field names: HTML, JavaScript, PHP

These are related, but they are not interchangeable:

```html
<input id="draftMaxTokens" name="max_tokens" type="number">
```

- `id="draftMaxTokens"` lets JavaScript find the element.
- `name="max_tokens"` is the field name for a normal HTML form submission.
- In a JavaScript `fetch()`, the JSON property must be written explicitly. The `name` attribute alone does not add it to JSON.
- The controller receives the submitted property by its request key: `$validated['max_tokens']`.
- PHP convention usually uses camelCase for local variables/properties: `$maxTokens`.
- Provider APIs may use a different key, such as Ollama `num_predict`.

Write down the mapping:

| Boundary | Example name |
|---|---|
| HTML element ID | `draftMaxTokens` |
| JSON/request key | `max_tokens` |
| Validated PHP value | `$validated['max_tokens']` |
| Job property | `$maxTokens` / `$this->maxTokens` |
| Service parameter | `$maxTokens` |
| Ollama request key | `options.num_predict` |

If any boundary is missing or spelled differently, the value will stop moving.

## 4. Example: pass a custom token limit through the AI draft flow

The current draft path is asynchronous. The controller queues a job; the job calls the generator; the generator calls the selected provider. Follow this order when adding a value.

For this example, edit the existing view, controller, job, generator, and feature test. Do not create a model, table, migration, or separate controller: the token limit is request-specific and is not being saved as durable data.

### Step 4.1: Add the input in the existing Blade section

Put it inside the AI drafting `<fieldset>` in `resources/views/Submission/OrgSubmit.blade.php`, near the provider and tone selectors. Do not add a separate form or a new page for one setting:

```blade
<div>
    <label for="draftMaxTokens" class="form-label">Maximum output tokens</label>
    <input
        id="draftMaxTokens"
        name="max_tokens"
        class="form-control"
        type="number"
        min="50"
        max="4000"
        step="1"
        value="900"
        required>
    <div class="form-text">
        This is an output limit, not a promise that the model will use that many tokens.
    </div>
</div>
```

If keeping the existing per-type defaults, add this element lookup beside the other view lookups in the script:

```javascript
const draftMaxTokensInput = document.getElementById('draftMaxTokens');
```

Then update the value inside the existing `updateContentTypeFields()` function:

```javascript
draftMaxTokensInput.value = isArticle ? '4000' : '900';
```

This keeps the displayed default aligned with content type. A fixed `value="900"` will also be sent for articles if the browser sends the field, overriding the server default. `name` helps if the control is later used in a normal form; the current JavaScript `fetch()` still needs to add the JSON property explicitly.

### Step 4.2: Include the value in the existing `fetch()` body

Find the existing click handler and POST to `/api/submissions/generate-draft` in the same Blade file. Read the input inside the click handler so the latest user-edited value is sent:

```javascript
const maxTokens = Number(document.getElementById('draftMaxTokens').value);
const response = await fetch('/api/submissions/generate-draft', {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content
    },
    body: JSON.stringify({
        submission_type: document.querySelector('input[name="submission_type"]:checked').value,
        prompt,
        llm_provider: draftProvider.value,
        tone: document.getElementById('draftTone').value,
        max_tokens: maxTokens
    })
});
```

In the existing handler, keep its current error handling and polling code; add only the input read and `max_tokens` property. Do not initialize `maxTokens` at the top of the script, because that would read the field before the user edits it. Also, a local JavaScript variable is not sent to Laravel unless it is included in the request body. Browser `min`/`max` attributes improve the input experience but do not replace backend validation.

### Step 4.3: Validate in the controller before queuing

In `app/Http/Controllers/SubmissionController.php`, add a rule inside the existing `$request->validate([...])` in `generateSubmissionDraft()`. Keep the request key exactly `max_tokens`:

```php
'max_tokens' => ['sometimes', 'integer', 'min:50', 'max:4000'],
```

`sometimes` keeps older callers working if they omit the field. The server still owns validation; HTML `min` and `max` are only browser hints. If the value is outside the range, Laravel returns a validation response (422 for JSON), and execution stops before dispatch.

After validation, calculate a server-side default:

```php
$maxTokens = $validated['max_tokens']
    ?? ($validated['submission_type'] === Submission::TYPE_WEBSITE_ARTICLE ? 4000 : 900);
```

Place that calculation immediately after validation, before `GenerateSubmissionDraft::dispatch(...)`. Append `$maxTokens` to the dispatch arguments:

```php
GenerateSubmissionDraft::dispatch(
    (int) $request->user()->id,
    $requestId,
    $validated['prompt'],
    $validated['submission_type'],
    $validated['llm_provider'],
    $validated['tone'],
    $maxTokens
);
```

The dispatch order must match the job constructor order. Keep the existing request ID/cache/status behavior; this feature only adds another validated value to the same queued workflow.

Avoid silently clamping invalid input. Reject values outside the supported range with a validation error, so the user knows what happened.

### Step 4.4: Carry it through the job

In `app/Jobs/GenerateSubmissionDraft.php`, append the token value as an integer constructor property:

```php
public function __construct(
    public int $userId,
    public string $requestId,
    public string $prompt,
    public string $submissionType,
    public string $provider,
    public string $tone,
    public int $maxTokens
) {}
```

In `handle()`, keep the existing user-specific API-key lookup. Add the token value to the generator call in the same order as the service signature:

```php
$result = $generator->generate(
    $this->prompt,
    $this->submissionType,
    $this->provider,
    $this->tone,
    $this->maxTokens,
    $apiKey
);
```

The same value now has three related PHP names: `$maxTokens` in the controller, `$maxTokens` in the constructor, and `$this->maxTokens` in the job. Keep the controller dispatch and constructor order aligned. Search all callers of `generate()` before changing its signature; a required parameter can break any call site you miss.

### Step 4.5: Accept it in the service and map it to the provider

In `app/Services/SubmissionDraftGenerator.php`, add an `int $maxTokens` parameter to `generate()`. Since the existing API-key parameter is nullable/optional, put the required token value before it:

```php
public function generate(
    string $prompt,
    string $submissionType,
    string $provider,
    string $tone,
    int $maxTokens,
    ?string $apiKey = null
): array
```

Inside `generate()`, remove the old assignment that chooses `900` or `4000` based on content type. The validated/defaulted value now comes from the controller and must be passed to the existing provider methods instead. This changes neither prompt construction nor the response validation rules.

The provider parameter names differ:

```php
// OpenAI
'max_completion_tokens' => $maxTokens,

// Gemini
'maxOutputTokens' => $maxTokens,

// DeepSeek
'max_tokens' => $maxTokens,

// Ollama
'options' => [
    'temperature' => 0.3,
    'num_predict' => $maxTokens,
],
```

Do not edit the separate reviewer enhancement limit in `SubmissionController::enhance()` unless the requirement explicitly includes that workflow.

The requested `max_tokens` value is only an output ceiling, not the number actually generated. For actual usage, read the metadata returned by the provider: Ollama reports `prompt_eval_count` and `eval_count`; OpenAI/DeepSeek report `usage.prompt_tokens`, `usage.completion_tokens`, and `usage.total_tokens`; Gemini reports the corresponding counts in `usageMetadata`. Pass those values with the successful draft response. Show output tokens and total tokens separately, and say usage was not reported if the provider omits its metadata—never display the configured maximum as actual usage.

### Step 4.6: Prove each boundary in tests

Use `Http::fake()`; automated tests should not contact a live AI provider. Add the focused test in `tests/Feature/SubmissionContentEvaluationTest.php`, alongside the existing AI draft tests. The test class already has `RefreshDatabase`, `Http::fake()`, and a helper that runs the draft flow synchronously.

First, test that a custom value survives the HTTP request and reaches the provider. Add a method like this beside the existing Ollama draft tests:

```php
public function test_custom_token_limit_reaches_ollama(): void
{
    $submitter = User::factory()->org()->create();
    config([
        'services.ollama.base_url' => 'http://ollama.test',
        'services.ollama.model' => 'qwen3:8b',
    ]);
    Http::fake([
        'ollama.test/api/chat' => Http::response([
            'message' => [
                'content' => json_encode([
                    'body' => 'Students and faculty gathered for a research forum.',
                ]),
            ],
        ]),
    ]);

    $this->generateDraft($submitter, [
        'submission_type' => Submission::TYPE_SOCIAL_MEDIA,
        'prompt' => 'The university research forum took place today.',
        'llm_provider' => 'ollama',
        'tone' => 'professional',
        'max_tokens' => 333,
    ])
        ->assertOk()
        ->assertJsonPath('status', 'completed');

    Http::assertSent(fn (ClientRequest $request): bool =>
        $request->url() === 'http://ollama.test/api/chat'
        && $request['options']['num_predict'] === 333
    );
}
```

Then separately test the queued boundary with `Queue::fake()`. This confirms the controller put the value on the job before the worker runs it:

```php
public function test_custom_token_limit_is_kept_on_the_queued_job(): void
{
    $submitter = User::factory()->org()->create();
    Queue::fake();

    $this->actingAs($submitter)
        ->postJson('/api/submissions/generate-draft', [
            'submission_type' => Submission::TYPE_SOCIAL_MEDIA,
            'prompt' => 'The university research forum took place today.',
            'llm_provider' => 'ollama',
            'tone' => 'professional',
            'max_tokens' => 333,
        ])
        ->assertAccepted();

    Queue::assertPushed(
        GenerateSubmissionDraft::class,
        fn (GenerateSubmissionDraft $job): bool => $job->maxTokens === 333
    );
}
```

For invalid input, assert the request fails before a job is queued:

```php
$submitter = User::factory()->org()->create();
Queue::fake();

$this->actingAs($submitter)
    ->postJson('/api/submissions/generate-draft', [
        'submission_type' => Submission::TYPE_SOCIAL_MEDIA,
        'prompt' => 'The university research forum took place today.',
        'llm_provider' => 'ollama',
        'tone' => 'professional',
        'max_tokens' => 49,
    ])
    ->assertUnprocessable()
    ->assertJsonValidationErrors('max_tokens');

Queue::assertNothingPushed();
```

Also cover backward-compatible defaults:

1. Omitting `max_tokens` still sends `900` for social posts and `4000` for articles.
2. Keep the existing tests for response shape, provider error handling, and manual editing.

Do not replace an existing default-value assertion with the custom-value case; keep both so the test suite proves that customization works and old behavior remains intact.

## 5. Example: store multiple provider keys safely

“Multiple keys” can mean two different data models:

1. **One user can store one key for each provider.** A row is identified by `(user_id, provider)`. This is the common personal-key design.
2. **One user can store multiple keys for the same provider.** Add a key label/name and use a different uniqueness rule, such as `(user_id, provider, label)`. Do not accidentally implement this if the product only needs one key per provider.

For the first design, a single settings form can select a provider and save its key. The database holds separate rows, for example:

| user_id | provider | api_key |
|---:|---|---|
| 17 | openai | encrypted value |
| 17 | gemini | encrypted value |
| 17 | deepseek | encrypted value |

### Typical key-storage failure causes

| Symptom/cause | Why it breaks | Safer pattern |
|---|---|---|
| View sends `ai_service_name`, controller validates `provider` | Names do not match, so validation fails or the provider is missing | Make the HTML/JSON key and validation key identical |
| `user_id` is not set | The key cannot be associated with the signed-in user | Save through `$request->user()->aiKeys()` |
| `user_id` is not fillable during direct model creation | Mass assignment may discard or reject it | Use the relationship, or define the correct fillable fields |
| `Hash::make()` is used for a provider key | Hashing is one-way; the original key cannot be sent to the provider | Use Laravel's encrypted cast for secrets that must be read back |
| Secret column is too short | Encrypted data is longer than the original key and can be truncated | Use a `text` column for encrypted values |
| No unique `(user_id, provider)` index | Duplicate rows can accumulate or race during save | Add a composite unique index if only one key per provider is allowed |
| GET endpoint returns the API key | A secret can leak through JSON, logs, or browser tools | Return only `configured: true/false`; never return the secret |
| Tests only assert the settings page says “saved” | The key may still be unusable by the queued job | Test encryption at rest and the actual outgoing fake request header |

### View and route

The key form in `resources/views/AI/ai-settings.blade.php` uses:

```blade
<form method="POST" action="{{ route('ai.store') }}">
    @csrf

    <input type="password" name="api_key" autocomplete="new-password" required>

    <select name="provider" required>
        <option value="openai">OpenAI</option>
        <option value="gemini">Gemini</option>
        <option value="deepseek">DeepSeek</option>
    </select>

    <button type="submit">Save API key</button>
</form>
```

The `name` attributes are what a normal form POST sends. `@csrf` is required for a state-changing web form. The key field must not be repopulated with `old('api_key')` after validation fails.

The web route in `routes/web.php` maps the form to a controller and applies role middleware:

```php
Route::middleware('role:org,department')->group(function () {
    Route::get('/dashboard/ai-settings', [AIKeyController::class, 'create'])
        ->name('dashboard.ai-settings');

    Route::post('/dashboard/ai-settings', [AIKeyController::class, 'store'])
        ->name('ai.store');
});
```

For JSON API requests, `routes/api.php` uses API middleware and the URL is normally prefixed with `/api`. Check the actual route with:

```powershell
php artisan route:list --path=api-keys
php artisan route:list --name=ai
```

Do not make an API-key-management route public. Authentication is not the same as authorization: scope every read, update, and delete to the authenticated user.

### Migration: database shape

For a new table, a typical design is:

```php
Schema::create('ai_api_keys', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->string('provider', 32);
    $table->text('api_key');
    $table->timestamps();

    $table->unique(['user_id', 'provider']);
});
```

If the migration has already been applied to a database, do not edit the old migration and expect the deployed schema to change. Add a new forward migration to alter the existing table. Before adding a unique index, check for and resolve duplicate `(user_id, provider)` rows; the database correctly refuses to add a uniqueness constraint while duplicates remain.

Run migrations carefully:

```powershell
php artisan migrate:status
php artisan migrate
```

Never use `migrate:fresh` on a database with data to preserve.

### Model: encrypted cast and relationship

The `AIKey` model should protect the secret when serialized and transparently encrypt it at rest:

```php
class AIKey extends Model
{
    protected $table = 'ai_api_keys';

    protected $fillable = ['user_id', 'provider', 'api_key'];

    protected $hidden = ['api_key'];

    protected $casts = [
        'api_key' => 'encrypted',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
```

Add a relationship on `User`:

```php
public function aiKeys(): HasMany
{
    return $this->hasMany(AIKey::class);
}
```

`Hash::make()` is appropriate for passwords because passwords only need to be verified, not recovered. API keys must be sent to an external provider, so they need **reversible encryption**, not one-way hashing. Laravel's encrypted cast relies on `APP_KEY`; protect and back it up. Changing `APP_KEY` can make previously encrypted values unreadable.

### Controller: validate and save under the current user

The controller should validate the provider and key, then use the authenticated user's relationship:

```php
$validated = $request->validate([
    'provider' => ['required', Rule::in(['openai', 'gemini', 'deepseek'])],
    'api_key' => ['required', 'string', 'max:4096'],
]);

$request->user()->aiKeys()->updateOrCreate(
    ['provider' => $validated['provider']],
    ['api_key' => trim($validated['api_key'])]
);

return back()->with('success', 'API key saved.');
```

Using the relationship automatically scopes the row to the current user. Avoid accepting `user_id` from the form; a user must not be able to save or overwrite another user's key by changing a request parameter.

For a JSON status endpoint, report metadata rather than the key:

```php
return response()->json([
    'provider' => $provider,
    'configured' => $request->user()->aiKeys()
        ->where('provider', $provider)
        ->exists(),
]);
```

Never provide a `show` endpoint that returns the decrypted secret. To change a key, accept the new value and replace the old one.

### Queued job: look up the key for the right owner

Do not serialize an API key in the browser response, logs, or queue payload if it can be avoided. Pass the authenticated `userId` and provider into the job, then retrieve the user's key in `handle()`:

```php
$savedKey = AIKey::query()
    ->where('user_id', $this->userId)
    ->where('provider', $this->provider)
    ->first();

$apiKey = $savedKey?->api_key
    ?? config("services.{$this->provider}.key");
```

Confirm provider names before building configuration paths, and handle Ollama separately because local Ollama normally has no API key. A personal key should override the app-wide fallback only for its owner.

### Multiple-provider-key tests

Test more than “the form redirected successfully”:

1. Saving keys for two providers creates two provider-specific rows for one user.
2. Re-saving a provider updates that user's row rather than creating a duplicate.
3. A second user cannot see or overwrite the first user's key.
4. The raw database value is not the plaintext key.
5. Model serialization and API status responses do not include the decrypted key.
6. The queued AI request uses the correct user's decrypted key in the provider authorization header.
7. Validation failures do not flash the secret back into the session's old input.

The `AIKeyManagementTest` file demonstrates these patterns in this branch.

## 6. Route basics and URL debugging

Laravel routes connect HTTP method + URL to an action:

```php
Route::post('/submissions/generate-draft', [
    SubmissionController::class,
    'generateSubmissionDraft',
]);
```

The array means:

```text
[ControllerClass::class, 'methodName']
```

Route middleware controls who may reach that action:

```php
Route::middleware(['role:org,department'])->group(function () {
    // Routes inside this group require an allowed role.
});
```

For a web form, route names let Blade generate the URL:

```php
Route::post('/dashboard/ai-settings', [AIKeyController::class, 'store'])
    ->name('ai.store');
```

```blade
<form method="POST" action="{{ route('ai.store') }}">
    @csrf
</form>
```

Check a route instead of guessing its URL:

```powershell
php artisan route:list --path=submissions
php artisan route:list --name=ai
```

For API routes, check whether Laravel applies the `/api` prefix. A route declared as `/submissions/generate-draft` in `routes/api.php` is commonly called as `/api/submissions/generate-draft`.

## 7. Controller syntax: receive, validate, act, respond

The basic controller pattern:

```php
public function store(Request $request)
{
    $validated = $request->validate([
        'title' => ['required', 'string', 'max:255'],
        'notes' => ['nullable', 'string', 'max:5000'],
    ]);

    // Use validated input below this point.

    return response()->json([
        'message' => 'Saved.',
    ], 201);
}
```

Important details:

- `$request` is the HTTP request object.
- `$request->validate([...])` returns an array of validated values or automatically returns validation errors.
- `$validated['title']` is array access. The string key must match the incoming form/JSON key exactly.
- `nullable` allows `null`; it does not mean “anything is fine.”
- `sometimes` means validate the field when present.
- For JSON requests, validation failures commonly return HTTP 422 with an `errors` object.
- Return the correct response type: redirect for normal forms, JSON for fetch/API requests.

Use the authenticated user for ownership:

```php
$user = $request->user();
$user->aiKeys()->updateOrCreate(...);
```

Do not trust a submitted owner ID when the current user is already available.

## 8. PHP functions, methods, classes, and arguments

### Class and namespace

```php
namespace App\Services;

class ExampleService
{
    public function doWork(string $text, int $limit): array
    {
        return [];
    }
}
```

- `namespace` identifies the class's application location.
- `class ExampleService` defines the class.
- `public function doWork(...)` defines a method callable from other classes.
- `string` and `int` are parameter types.
- `: array` is the return type.

### Calling a method

```php
$result = $service->doWork($text, $limit);
```

Arguments are positional: the first value goes to the first parameter. Keep these aligned:

```text
controller dispatch arguments
  ↔ job constructor parameters
  ↔ job's service call arguments
  ↔ service method parameters
```

If a new argument is inserted in the middle, update every caller and test. Appending a new required parameter is often easier to reason about, but still search all callers:

```powershell
rg "->generate\(" app tests
```

### Variables versus strings

```php
$provider = 'openai';        // string literal
$maxTokens = 900;            // integer literal
$value = $validated['max_tokens']; // read array value
```

The `$` means a PHP variable. Array keys inside quotes are strings. These are different:

```php
$validated['provider']; // value posted under key "provider"
$validated['ai_provider']; // a different key; likely null/undefined
```

## 9. Database persistence basics

A database-backed feature normally requires all of these to agree:

1. **Migration:** table and columns exist.
2. **Model:** model points to the table and has appropriate casts/relationships.
3. **Mass assignment:** fields are allowed by `$fillable`, or explicitly assigned safely.
4. **Controller/service:** validated values are persisted.
5. **Test:** database state is asserted.

Example migration:

```php
Schema::create('example_records', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->string('label');
    $table->timestamps();
});
```

Example model save:

```php
$record = $request->user()->exampleRecords()->create([
    'label' => $validated['label'],
]);
```

Eloquent relationships can set foreign keys for you. This is usually safer than accepting `user_id` from the browser.

If a save appears successful but no row exists, check:

```powershell
php artisan migrate:status
```

Then inspect the route, validation errors, log, model table name, fillable/casts, and actual database connection. A test database is not necessarily the same database used by `php artisan serve`.

## 10. Queued work: where asynchronous features break

Use a queued job when a request can take a long time. The HTTP controller should respond quickly:

```php
GenerateSubmissionDraft::dispatch(
    $userId,
    $requestId,
    $prompt,
    $submissionType,
    $provider,
    $tone
);

return response()->json([
    'request_id' => $requestId,
    'status' => 'queued',
], 202);
```

The job contains serializable values and runs later:

```php
class GenerateSubmissionDraft implements ShouldQueue
{
    public function __construct(
        public int $userId,
        public string $prompt
    ) {}

    public function handle(SomeService $service): void
    {
        $service->run($this->prompt);
    }
}
```

If the job property/constructor argument is missing, the controller can accept the value but the worker will never see it. If the worker is not running, the job remains queued. For local Syncro development, use the queue command described in `README.md` or the supported `composer run dev`.

## 11. Test by boundary

### HTTP/provider request

```php
Http::fake([
    'api.openai.com/*' => Http::response([
        'choices' => [[
            'message' => ['content' => '{"headline":"","body":"A valid short draft."}'],
        ]],
    ]),
]);
```

Then assert the outgoing request:

```php
Http::assertSent(fn (ClientRequest $request): bool =>
    $request['max_completion_tokens'] === 250
);
```

### Queue

```php
Queue::fake();

// Send the request...

Queue::assertPushed(
    GenerateSubmissionDraft::class,
    fn (GenerateSubmissionDraft $job): bool => $job->maxTokens === 250
);
```

### Database

```php
$this->assertDatabaseHas('ai_api_keys', [
    'user_id' => $user->id,
    'provider' => 'openai',
]);
```

Do not compare a plaintext secret against the raw database value when the model uses encrypted storage. Instead, retrieve the model and confirm the cast decrypts it, while confirming the raw value differs from plaintext.

### Validation

```php
$response->assertUnprocessable()
    ->assertJsonValidationErrors('max_tokens');

Queue::assertNothingPushed();
```

Use `RefreshDatabase` so each feature test gets isolated database state.

## 12. A reliable debugging sequence

When a value appears to disappear, check it from the outside inward:

1. **View:** Does the input exist? Does its `id` match `getElementById()`?
2. **Browser request:** Is the exact JSON property present? Inspect DevTools → Network → request payload.
3. **Route:** Does the URL/method map to the expected controller?
   ```powershell
   php artisan route:list --path=submissions
   ```
4. **Validation:** Does the controller validate the exact incoming field name? Is the request returning 422?
5. **Dispatch:** Is the validated value included in the job constructor call?
6. **Job:** Does the constructor have the matching typed property? Does `handle()` pass it along?
7. **Service:** Does the method signature accept it? Is a hardcoded value overriding it?
8. **Provider/database:** Is the value/key actually in the outgoing request or saved row?
9. **Test:** Add a fake and assert the behavior at that boundary.
10. **Logs:** Check `storage/logs/laravel.log` for exceptions. Never log API keys or generated private content.

Common response clues:

| Symptom | First things to inspect |
|---|---|
| 404 | URL, route prefix, route binding |
| 401/403 | Authentication and authorization middleware |
| 419 | CSRF token for a web POST |
| 422 | Validation field names and rules |
| 500 | Laravel log and exception trace |
| Request says `queued` forever | Queue connection/worker and job failure state |
| Settings UI says “saved,” but provider call fails | Row ownership, provider name, encryption cast, worker key lookup, selected provider |
| One provider key overwrites another | Is provider included in the update lookup and uniqueness key? |
| Duplicate rows for same provider | Add/verify a composite uniqueness constraint and use `updateOrCreate()` |

## 13. A short skill-test workflow

When the question arrives:

1. Repeat the requested behavior in one sentence.
2. Search for the existing flow and closest test.
3. Identify the owner layer for each change.
4. Write down the exact request keys and PHP types.
5. Add a focused test with fakes.
6. Implement one boundary at a time.
7. Search every caller if a function signature changes.
8. Run the focused test, then formatting/build checks that apply.
9. Read the final diff and explain what the test proves—and what it does not prove.

Useful repository commands:

```powershell
# Locate a symbol or request field
rg "generateSubmissionDraft|max_tokens" app routes resources tests

# Inspect routes
php artisan route:list --path=submissions

# Run a focused feature test
php artisan test tests/Feature/SubmissionContentEvaluationTest.php

# Check PHP formatting
vendor/bin/pint --test

# Compile Blade views
php artisan view:cache

# Build frontend assets when frontend code changed
npm run build

# Check whitespace
git diff --check

# Review only your changes
git status --short
git diff
```

## 14. Internet research when AI tools are not allowed

When the test permits web research but prohibits AI, use the internet as a **reference library**, not as a substitute for understanding the task. Follow the test rules exactly. Do not paste private repository code, credentials, or personal data into external websites.

### A research loop that works under time pressure

1. **Inspect Syncro first.** Search the repository for the closest route, controller method, service, and test. Existing project code is often the best example because it matches the installed Laravel version and local conventions.
2. **Name the exact unknown.** Examples: “Laravel 12 validate integer with optional default,” “Laravel queued job constructor property,” or “Ollama `/api/chat` output token option.”
3. **Prefer primary documentation.** Use Laravel 12 docs for Laravel APIs, PHP Manual for language syntax, and the provider's own docs for provider payloads.
4. **Check the version.** A code sample for Laravel 8 or an older Meta Graph API may look plausible but not match this repository.
5. **Read the small relevant section.** Confirm the method signature, required imports, return type, and example. Avoid spending the test reading broad tutorials.
6. **Translate the finding into this codebase.** Keep Syncro's roles, validation, tests, queue conventions, and existing services.
7. **Verify locally immediately.** Run the focused test, route list, formatter, or PHP syntax check before adding more changes.

If search results disagree, trust the current official documentation for the installed version, then compare it with working usage in this repository. Do not paste code you cannot explain line by line.

### Official references to bookmark

**Laravel 12**

- [Routing](https://laravel.com/docs/12.x/routing)
- [Controllers](https://laravel.com/docs/12.x/controllers)
- [Validation](https://laravel.com/docs/12.x/validation)
- [Requests and input](https://laravel.com/docs/12.x/requests)
- [Blade templates](https://laravel.com/docs/12.x/blade)
- [Database migrations](https://laravel.com/docs/12.x/migrations)
- [Eloquent models](https://laravel.com/docs/12.x/eloquent)
- [Eloquent relationships](https://laravel.com/docs/12.x/eloquent-relationships)
- [Encryption](https://laravel.com/docs/12.x/encryption)
- [Queues](https://laravel.com/docs/12.x/queues)
- [HTTP client and fakes](https://laravel.com/docs/12.x/http-client)
- [Testing](https://laravel.com/docs/12.x/testing)

**Language and integrations**

- [PHP Manual](https://www.php.net/manual/en/)
- [Ollama API](https://github.com/ollama/ollama/blob/main/docs/api.md)
- [Meta Pages API](https://developers.facebook.com/docs/pages-api/)

For provider API limits, find the endpoint-specific documentation for the configured model and provider. Parameter names are not interchangeable between vendors.

### Search effectively

Use the smallest search query that answers a specific question. Examples:

```text
Laravel 12 validate optional integer max rule
Laravel 12 encrypted Eloquent cast
Laravel 12 Queue::fake assertPushed job property
Ollama API chat num_predict option
Meta Pages API publish multiple photos page feed
```

When a result gives you a snippet, open the source page and verify:

- the version matches;
- the method/field is still supported;
- the value's type and nesting are correct;
- the code applies to the endpoint being used;
- the source is official or corroborated.

### Safe use of IDE features

Autocomplete and language-server completion can help you recall class names and method signatures if the test rules permit them. They do not prove behavior or correct architecture. Treat every suggestion as unverified: inspect the method definition, imports, and tests. If the rules prohibit AI-assisted completion, disable those tools for the test and type the code yourself.

## 15. Syncro feature maps

These are navigation maps for understanding existing behavior. Search and read the actual branch before changing anything.

### A. Submission AI draft and custom token limit

**Main flow**

```text
resources/views/Submission/OrgSubmit.blade.php
    reads prompt/provider/tone/token value
    POSTs JSON to /api/submissions/generate-draft
        ↓
routes/web.php
    defines the POST/GET draft endpoints and role middleware
        ↓
app/Http/Controllers/SubmissionController.php
    generateSubmissionDraft() validates and dispatches
        ↓
app/Jobs/GenerateSubmissionDraft.php
    carries values while queued and calls the generator
        ↓
app/Services/SubmissionDraftGenerator.php
    maps values to OpenAI/Gemini/DeepSeek/Ollama request fields
        ↓
Blade polls status; generated text is applied to the editable form
```

**Questions to ask while tracing it**

- Does the JSON key exactly match the controller's validation key?
- Is the new value added to the job dispatch, constructor, and service call?
- Does the service's parameter order match the call?
- Is the generator still replacing the user's value with a hardcoded default?
- Does each provider use its own option name?
- Does invalid input return 422 before the job is queued?
- Is a draft still only a draft, with manual editing and submission kept separate?

**Test location:** `tests/Feature/SubmissionContentEvaluationTest.php`. It already uses `Http::fake()` to inspect provider requests. Assert a custom value in the final HTTP payload, and separately test invalid values and default behavior.

### B. User-saved provider API keys

**Main flow**

```text
resources/views/AI/ai-settings.blade.php
    form sends provider and api_key
        ↓
routes/web.php or routes/api.php
    authenticated route maps to AIKeyController
        ↓
app/Http/Controllers/AIKeyController.php
    validates provider/key and saves under request user
        ↓
app/Models/User.php
    aiKeys() relationship scopes rows to the owner
        ↓
app/Models/AIKey.php
    table mapping, encrypted cast, hidden secret
        ↓
database/migrations/
    user_id, provider, encrypted api_key storage
        ↓
app/Jobs/GenerateSubmissionDraft.php
    loads the current user's provider key for the queued request
```

**When debugging “saved, but the provider cannot use it”**

Check these in order:

1. The input field names (`provider`, `api_key`) match controller validation keys.
2. The controller gets the owner from `$request->user()`, not from a submitted `user_id`.
3. The relationship sets the correct foreign key and `updateOrCreate()` lookup includes `provider`.
4. The key is encrypted reversibly, not hashed; the model cast decrypts it on access.
5. The database column can store the longer encrypted value.
6. The job looks up the key for both the correct `user_id` and `provider`.
7. The generator receives the actual key, not a string naming a config path.
8. The provider HTTP request uses the expected header, and the test checks it with `Http::fake()`.

**Multiple keys means multiple rows.** For one key per provider per user, save one row per `(user_id, provider)` pair and enforce that pair as unique. If multiple keys for the same provider are intended, add a label/identifier and define uniqueness around it. A single password input does not hold a collection of keys; the provider selector chooses which row to create or update.

**Tests:** `tests/Feature/AIKeyManagementTest.php`. Cover encryption at rest, key ownership, no secret in JSON/session, and the outgoing authorization header. Never put real credentials in tests.

### C. Social post submission and Meta publishing

**Submission/review path**

```text
resources/views/Submission/OrgSubmit.blade.php
    submitter enters post/article and chooses review destination
        ↓
routes/web.php
    submit page and submission API routes with role middleware
        ↓
app/Http/Controllers/SubmissionController.php
    validates and stores the submission
        ↓
app/Models/Submission.php
    submission type, content, status, links, media, scheduling data
        ↓
review and lifecycle controllers/services
    approve, reject, revise, or schedule publication
```

**Scheduled Facebook publication path**

```text
app/Http/Controllers/SubmissionLifecycleController.php
    parses chosen local schedule via AppTime and saves schedule
        ↓
routes/console.php
    registers the scheduled command
        ↓
app/Console/Commands/PublishScheduledSubmissions.php
    invokes the publishing service
        ↓
app/Services/SocialMediaPublisher.php
    selects due approved social posts and calls Meta Graph API
        ↓
records publish status, post ID/URL, errors, lifecycle update
```

For local development, the scheduler must actually be running. `php artisan serve` alone does not run it. Check registration with `php artisan schedule:list`; run `php artisan schedule:work` during local development if the dev script does not already start it.

The current publisher has deliberate media limitations. Multiple files may be accepted/stored for a submission while the Meta publishing path still supports only a narrower set. Do not remove a validation guard unless the corresponding upload/publish workflow exists. Multi-image and video publication need provider-specific request flows, response handling, duplicate protection, and tests.

**Tests:** `tests/Feature/MetaPublishingTest.php` and `tests/Feature/SubmissionEnhancementsAndDuplicateCheckTest.php`. Use `Http::fake()` and test both successful responses and failures. Never send live posts in automated tests.

## 16. Syntax and time-management card

### PHP and Laravel punctuation to recognize

| Syntax | Meaning | Example |
|---|---|---|
| `$name` | PHP variable | `$maxTokens = 900;` |
| `->` | Call method/read instance property | `$request->user()` |
| `::` | Static method/class constant | `Submission::TYPE_SOCIAL_MEDIA` |
| `[]` | Array literal or lookup | `$validated['provider']` |
| `=>` | Array key/value pair | `'max_tokens' => ['integer']` |
| `?->` | Null-safe method/property access | `$savedKey?->api_key` |
| `?string` | Nullable string type | `?string $apiKey` |
| `: array` | Declared return type | `function values(): array` |
| `fn (...) => ...` | Short closure, often used in assertions | `fn ($job) => $job->maxTokens === 250` |

### If you forget what to type

Do not try to recall an entire feature at once. Type and validate one small layer:

1. Find the route and confirm its URL/method.
2. Add or locate the controller method.
3. Add validation and test that invalid input is rejected.
4. Pass one value to the job/service and search all call sites.
5. Add the provider/database operation behind a fake or isolated test.
6. Wire the view to the exact request key.
7. Run the focused test and inspect the request payload or database row.

Keep a paper mapping next to you:

```text
UI id/name → request key → validated key → PHP variable → job property
→ service argument → database/provider field → assertion in test
```

For example:

```text
draftMaxTokens → max_tokens → $validated['max_tokens'] → $maxTokens
→ $job->maxTokens → generate(..., $maxTokens) → options.num_predict
```

### A practical 30-minute allocation

Adjust to the test length, but protect time for verification:

- **First 3–5 minutes:** restate requirements, inspect current implementation and test.
- **Next 5 minutes:** identify request/ownership/status flow and write the mapping.
- **Middle:** implement the smallest complete vertical slice.
- **Final 20–25%:** run focused tests, inspect errors/diff, make one correction if needed, explain the result.

If blocked on syntax, search the official docs for just that syntax, then return to the code. If blocked on behavior, inspect the closest existing test. Avoid starting a broad refactor because one field is not arriving.

## 17. Most important reminders

- A browser field is not backend validation.
- A JSON property is not automatically a PHP variable; controller, job, and service must each pass it.
- If names differ, write the mapping down and verify each boundary.
- A database feature needs a migration, model behavior, persistence code, and database tests.
- Use encryption—not one-way hashing—for credentials that must later be sent to a provider.
- Scope personal data by the authenticated user on every read/write/delete.
- Never return or log decrypted API keys.
- External integrations belong behind Laravel HTTP fakes in automated tests.
- Token caps are maximum output budgets, not actual token usage or quality guarantees.
- Small edits with focused tests are easier to explain and safer than broad rewrites.
