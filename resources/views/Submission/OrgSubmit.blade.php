@extends('layouts.app')

@section('content')
<div class="container-fluid p-4">
    
    <div class="mb-4">
        <h1 class="h3 fw-bold">Submit Content</h1>
        <p class="text-muted">
            @if(auth()->user()->isDepartment())
                Submit university-wide content to PAIR for publication.
            @else
                Choose whether this submission is for your Department or the PAIR office.
            @endif
        </p>
    </div>

    <div class="row justify-content-center">
        <div class="col-lg-8">
            
            <div class="card shadow-sm border-0">
                <div class="card-body p-4">
                    <div id="submissionFeedback" class="alert d-none mb-3" role="alert" aria-live="assertive"></div>
                    <form id="submissionForm">
                        @csrf
                        
                        <fieldset class="mb-4">
                            <legend class="form-label fw-bold fs-6">What are you submitting?</legend>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <input class="btn-check" type="radio" name="submission_type" id="typeSocial" value="social_media" checked>
                                    <label class="card content-type-card h-100 p-3" for="typeSocial" role="button">
                                        <span class="fw-semibold"><i class="fas fa-share-nodes text-primary me-2"></i>Social media post</span>
                                        <span class="small text-muted mt-2">A concise, informational post for university social channels.</span>
                                    </label>
                                </div>
                                <div class="col-md-6">
                                    <input class="btn-check" type="radio" name="submission_type" id="typeArticle" value="website_article">
                                    <label class="card content-type-card h-100 p-3" for="typeArticle" role="button">
                                        <span class="fw-semibold"><i class="fas fa-newspaper text-primary me-2"></i>USJR website article</span>
                                        <span class="small text-muted mt-2">A detailed article draft for the official university website.</span>
                                    </label>
                                </div>
                            </div>
                            <small class="text-muted d-block mt-2">Submissions are reviewed before publication. Approved social posts can be scheduled for the university Facebook Page; website articles require the university CMS.</small>
                        </fieldset>

                        <div class="mb-4">
                            <label class="form-label fw-bold">Send this submission to</label>
                            @if(auth()->user()->department_id && !auth()->user()->isDepartment())
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="review_destination" id="destinationDepartment" value="department" checked>
                                <label class="form-check-label" for="destinationDepartment">
                                    {{ auth()->user()->department?->displayName() ?? 'My Department' }}
                                </label>
                            </div>
                            @endif
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="review_destination" id="destinationPair" value="pair" @checked(auth()->user()->isDepartment() || !auth()->user()->department_id) @if(auth()->user()->isDepartment()) required @endif>
                                <label class="form-check-label" for="destinationPair">PAIR — school-wide publication</label>
                            </div>
                            <small class="text-muted d-block mt-2">
                                @if(auth()->user()->isDepartment())
                                    PAIR oversees official university publications on the website and social media.
                                @else
                                    PAIR can oversee all submissions. Department submissions are reviewed by your Department.
                                @endif
                            </small>
                        </div>

                        <div class="mb-4">
                            <fieldset class="border rounded p-3 mb-4 bg-light">
                                <legend class="float-none w-auto px-2 fs-6 fw-bold">Use AI to draft, or write it yourself</legend>
                                <label for="draftPrompt" class="form-label">What should the post or article say?</label>
                                <textarea
                                    id="draftPrompt"
                                    class="form-control"
                                    rows="4"
                                    maxlength="6000"
                                    placeholder="Describe what happened and include the confirmed date, location, people involved, key details, and any important context."></textarea>
                                <div class="form-text mb-3">The more accurate detail you provide, the more useful the draft. The AI must not invent missing facts.</div>
                                <div class="d-flex flex-wrap gap-2 align-items-center">
                                    <select id="draftProvider" class="form-select" style="max-width: 180px;" aria-label="AI provider">
                                        <option value="ollama" @disabled(! ($configuredProviders['ollama'] ?? false))>Ollama (local)</option>
                                        <option value="openai" @disabled(! ($configuredProviders['openai'] ?? false))>OpenAI</option>
                                        <option value="gemini" @disabled(! ($configuredProviders['gemini'] ?? false))>Gemini</option>
                                        <option value="deepseek" @disabled(! ($configuredProviders['deepseek'] ?? false))>DeepSeek</option>
                                    </select>
                                    <select id="draftTone" class="form-select" style="max-width: 190px;" aria-label="Draft tone">
                                        <option value="formal">Formal tone</option>
                                        <option value="professional">Professional tone</option>
                                        <option value="friendly">Friendly tone</option>
                                        <option value="enthusiastic">Enthusiastic tone</option>
                                        <option value="urgent">Urgent tone</option>
                                    </select>
                                    <div style="max-width: 190px;">
                                        <label for="draftMaxTokens" class="form-label mb-1">Maximum output tokens</label>
                                        <input id="draftMaxTokens" class="form-control" type="number" min="50" max="4000" step="1" value="900" required aria-describedby="draftMaxTokensHelp">
                                        <div id="draftMaxTokensHelp" class="form-text">The model may use fewer tokens. Very low limits can cut off a draft.</div>
                                    </div>
                                    <button
                                        type="button"
                                        class="btn btn-outline-primary"
                                        id="generateDraftButton"
                                        @disabled(! collect($configuredProviders ?? [])->contains(true))>
                                        <i class="bi bi-magic me-1"></i> Generate draft
                                    </button>
                                </div>
                                @if(! collect($configuredProviders ?? [])->contains(true))
                                    <div class="form-text text-warning mt-2">AI drafting is unavailable. You can still write your post or article manually below.</div>
                                @endif
                                <div id="draftMessage" class="alert d-none mt-3 mb-0 py-2" role="status" aria-live="polite"></div>
                            </fieldset>

                            <div id="articleTitleGroup" class="mb-3 d-none">
                                <label for="articleTitle" class="form-label fw-bold">Article headline</label>
                                <input
                                    id="articleTitle"
                                    name="article_title"
                                    class="form-control"
                                    type="text"
                                    maxlength="255"
                                    placeholder="Write a clear, factual headline">
                            </div>
                            <label for="caption" id="contentLabel" class="form-label fw-bold">
                                <i class="fas fa-file-alt text-primary"></i> Social media post
                            </label>
                            <textarea 
                                id="caption" 
                                name="original_caption" 
                                class="form-control" 
                                rows="5"
                                minlength="10"
                                maxlength="2200"
                                placeholder="Your generated draft will appear here. You can also write your submission manually."
                                required></textarea>
                            <div class="form-text">The generated text is only a draft. Review and edit it before submitting.</div>
                            <small id="contentHelp" class="text-muted d-block mt-2">
                                <i class="fas fa-info-circle"></i> Keep it concise. Maximum 2,200 characters.
                            </small>
                        </div>

                        <div class="mb-4">
                            <label for="scheduled_post_at" class="form-label fw-bold">
                                <i class="fas fa-calendar-alt text-primary"></i> Preferred Publication Date &amp; Time (Optional)
                            </label>
                            <input 
                                type="datetime-local" 
                                id="scheduled_post_at" 
                                name="scheduled_post_at" 
                                class="form-control"
                                min="{{ \App\Support\AppTime::now()->format('Y-m-d\TH:i') }}">
                            <small class="text-muted d-block mt-2">
                                <i class="fas fa-info-circle"></i> Share your preferred time with the review team. This is a request, not a confirmed schedule.
                            </small>
                        </div>

                        <div class="mb-4">
                            <label for="links" class="form-label fw-bold">
                                <i class="fas fa-link text-primary"></i> Related Links (Optional)
                            </label>
                            <input 
                                type="url" 
                                id="links" 
                                name="links[]" 
                                class="form-control mb-2" 
                                placeholder="https://example.com">
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="addLinkInput()">
                                + Add Another Link
                            </button>
                            <small class="text-muted d-block mt-2">
                                <i class="fas fa-info-circle"></i> Add links to related articles, events, or resources
                            </small>
                        </div>

                        <div class="mb-4">
                            <label for="media" class="form-label fw-bold">
                                <i class="fas fa-photo-film text-primary"></i> Upload Pictures &amp; Videos (Optional)
                            </label>
                            <div class="form-control p-3 text-center" style="border: 2px dashed #dee2e6; cursor: pointer;" id="dropZone">
                                <i class="fas fa-cloud-upload-alt text-primary" style="font-size: 2.2rem;"></i>
                                <p class="text-dark fw-semibold mt-2 mb-0">Drag and drop pictures or videos here, or click to browse</p>
                                <small class="text-muted">Add up to 10 files: pictures, videos, documents — max 50&nbsp;MB each and 100&nbsp;MB total. Selecting or dropping more files adds them to your current selection.</small>
                                <input 
                                    type="file" 
                                    id="media" 
                                    name="media[]" 
                                    class="form-control d-none" 
                                    multiple 
                                    accept=".jpg,.jpeg,.jpe,.jfif,.png,.webp,.gif,.avif,.bmp,.heic,.heif,.tif,.tiff,.mp4,.mov,.webm,.ogg,.avi,.mkv,.wmv,.m4v,.3gp,.doc,.docx,.pdf,.txt,image/*,video/*,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,text/plain">
                            </div>
                            <div id="mediaUploadMessage" class="form-text mt-2" role="status" aria-live="polite">
                                You can choose files more than once; each selection will be added to the list below.
                            </div>
                            <div id="mediaPreview" class="mt-3"></div>
                        </div>

                        
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-lg flex-grow-1">
                                <i class="fas fa-paper-plane"></i> Submit for Review
                            </button>
                            <a href="{{ route(auth()->user()->isDepartment() ? 'dashboard' : 'org.dashboard') }}" class="btn btn-outline-secondary btn-lg">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
            <div class="alert alert-info mt-4 border-0">
                <i class="fas fa-lightbulb"></i>
                <strong>Pro Tip:</strong> Include key details like dates, event names, and main points to help reviewers prepare your publication.
            </div>
        </div>
    </div>
</div>

<style>
    .content-type-card {
        cursor: pointer;
        transition: border-color .15s ease, box-shadow .15s ease;
    }

    .btn-check:checked + .content-type-card {
        border-color: var(--bs-primary);
        box-shadow: 0 0 0 .15rem rgba(var(--bs-primary-rgb), .15);
    }

    .btn-check:focus-visible + .content-type-card {
        outline: 2px solid var(--bs-primary);
        outline-offset: 2px;
    }
</style>

<script>
function addLinkInput() {
    const linksContainer = document.getElementById('linksContainer') || createLinksContainer();
    const input = document.createElement('input');
    input.type = 'url';
    input.name = 'links[]';
    input.className = 'form-control mb-2';
    input.placeholder = 'https://example.com';
    linksContainer.appendChild(input);
}

function createLinksContainer() {
    const container = document.createElement('div');
    container.id = 'linksContainer';
    document.getElementById('links').parentElement.parentElement.insertBefore(container, document.getElementById('links').parentElement.nextElementSibling);
    return container;
}

const dropZone = document.getElementById('dropZone');
const mediaInput = document.getElementById('media');
const mediaPreview = document.getElementById('mediaPreview');
const mediaUploadMessage = document.getElementById('mediaUploadMessage');
let selectedMediaFiles = [];
let mediaPreviewObjectUrls = [];
const contentTypeInputs = document.querySelectorAll('input[name="submission_type"]');
const articleTitleGroup = document.getElementById('articleTitleGroup');
const articleTitleInput = document.getElementById('articleTitle');
const contentInput = document.getElementById('caption');
const contentLabel = document.getElementById('contentLabel');
const contentHelp = document.getElementById('contentHelp');
const draftMaxTokensInput = document.getElementById('draftMaxTokens');
let draftMaxTokensTouched = false;

function updateContentTypeFields() {
    const isArticle = document.querySelector('input[name="submission_type"]:checked').value === 'website_article';
    if (!draftMaxTokensTouched) {
        draftMaxTokensInput.value = isArticle ? '4000' : '900';
    }
    articleTitleGroup.classList.toggle('d-none', !isArticle);
    articleTitleInput.disabled = !isArticle;
    articleTitleInput.required = isArticle;
    contentLabel.innerHTML = isArticle
        ? '<i class="fas fa-file-alt text-primary"></i> Article body'
        : '<i class="fas fa-file-alt text-primary"></i> Social media post';
    contentInput.rows = isArticle ? 14 : 5;
    contentInput.minLength = isArticle ? 100 : 10;
    contentInput.maxLength = isArticle ? 12000 : 2200;
    contentInput.placeholder = isArticle
        ? 'Write the complete article body. Include confirmed context, details, and relevant links.'
        : 'Write a concise, informational post. Include confirmed dates, locations, and key details.';
    contentHelp.innerHTML = isArticle
        ? '<i class="fas fa-info-circle"></i> Write a detailed article body of 100 to 12,000 characters.'
        : '<i class="fas fa-info-circle"></i> Keep it concise. Maximum 2,200 characters.';
}

draftMaxTokensInput.addEventListener('input', () => {
    draftMaxTokensTouched = true;
});
contentTypeInputs.forEach((input) => input.addEventListener('change', updateContentTypeFields));
updateContentTypeFields();

const draftProvider = document.getElementById('draftProvider');
const availableProvider = Array.from(draftProvider.options).find((option) => !option.disabled);
if (availableProvider) draftProvider.value = availableProvider.value;

function applyGeneratedDraft(data) {
    const typeInput = document.querySelector(`input[name="submission_type"][value="${data.submission_type}"]`);
    if (typeInput && !typeInput.checked) {
        typeInput.checked = true;
        typeInput.dispatchEvent(new Event('change', { bubbles: true }));
    }

    contentInput.value = data.original_caption;
    if (data.submission_type === 'website_article') {
        articleTitleInput.value = data.article_title || '';
    }
}

function draftTokenUsageSummary(usage) {
    const outputTokens = Number.isInteger(usage?.output_tokens) && usage.output_tokens >= 0
        ? usage.output_tokens
        : null;
    const totalTokens = Number.isInteger(usage?.total_tokens) && usage.total_tokens >= 0
        ? usage.total_tokens
        : null;

    if (outputTokens !== null && totalTokens !== null) {
        return `${outputTokens} output tokens used (${totalTokens} total including the prompt).`;
    }
    if (outputTokens !== null) {
        return `${outputTokens} output tokens used.`;
    }
    if (totalTokens !== null) {
        return `${totalTokens} total tokens used, including the prompt.`;
    }

    return 'Token usage was not reported by the provider.';
}

document.getElementById('generateDraftButton').addEventListener('click', async (event) => {
    const prompt = document.getElementById('draftPrompt').value.trim();
    const message = document.getElementById('draftMessage');
    const button = event.currentTarget;
    const startingContent = contentInput.value;
    const startingTitle = articleTitleInput.value;
    const startingType = document.querySelector('input[name="submission_type"]:checked').value;
    if (prompt.length < 10) {
        message.className = 'alert alert-warning mt-3 mb-0 py-2';
        message.textContent = 'Add a few details about the event before asking AI to draft the content.';
        document.getElementById('draftPrompt').focus();
        return;
    }

    button.disabled = true;
    const originalButtonContent = button.innerHTML;
    button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Generating…';
    message.className = 'alert alert-info mt-3 mb-0 py-2';
    message.textContent = 'Draft queued. It may take a few minutes for a local model; you can keep writing while it works.';

    try {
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
                max_tokens: Number(draftMaxTokensInput.value)
            })
        });
        const request = await response.json().catch(() => null);
        if (response.status !== 202 || !request?.request_id) {
            const errors = request?.errors ? Object.values(request.errors).flat().join(' ') : '';
            throw new Error(errors || request?.message || 'Could not start AI drafting. Write your submission manually.');
        }

        let result = null;
        for (let attempt = 0; attempt < 190; attempt++) {
            await new Promise((resolve) => window.setTimeout(resolve, 2000));
            const statusResponse = await fetch(`/api/submissions/generate-draft/${encodeURIComponent(request.request_id)}`, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            });
            const status = await statusResponse.json().catch(() => null);
            if (!statusResponse.ok || !status || !['queued', 'running', 'completed', 'failed'].includes(status.status)) {
                throw new Error(status?.message || 'Could not check the draft status. You can continue writing manually.');
            }
            if (status.status === 'running') {
                message.textContent = 'The AI model is writing your draft. You can continue editing; your changes will be preserved.';
            }
            if (status.status === 'completed' || status.status === 'failed') {
                result = status.result;
                break;
            }
        }

        if (!result) throw new Error('Draft generation is taking longer than expected. You can continue writing manually.');
        if (!result.success) throw new Error(result.message || 'AI drafting is unavailable. Write your submission manually.');

        message.className = 'alert alert-success mt-3 mb-0 py-2';
        const tokenUsageSummary = draftTokenUsageSummary(result.data.token_usage);
        const contentChangedWhileWaiting = contentInput.value !== startingContent
            || articleTitleInput.value !== startingTitle
            || document.querySelector('input[name="submission_type"]:checked').value !== startingType;

        if (contentChangedWhileWaiting) {
            message.textContent = `Draft finished: ${tokenUsageSummary} Your edits were kept; apply the AI draft only if you want to replace them. `;
            const applyButton = document.createElement('button');
            applyButton.type = 'button';
            applyButton.className = 'btn btn-sm btn-outline-success ms-2';
            applyButton.textContent = 'Apply AI draft';
            applyButton.addEventListener('click', () => {
                applyGeneratedDraft(result.data);
                message.textContent = `Draft applied. ${tokenUsageSummary} Review and edit it before submitting.`;
                contentInput.focus();
            }, { once: true });
            message.appendChild(applyButton);
        } else {
            applyGeneratedDraft(result.data);
            message.textContent = `Draft finished: ${tokenUsageSummary} Review and edit it before submitting.`;
            contentInput.focus();
        }
    } catch (error) {
        message.className = 'alert alert-warning mt-3 mb-0 py-2';
        message.textContent = error.message === 'Failed to fetch'
            ? 'Could not reach the AI service. You can still write the submission manually.'
            : error.message || 'AI drafting is unavailable. You can still write the submission manually.';
        contentInput.focus();
    } finally {
        button.disabled = false;
        button.innerHTML = originalButtonContent;
    }
});

dropZone.addEventListener('click', (event) => {
    if (event.target !== mediaInput) mediaInput.click();
});

dropZone.addEventListener('dragover', (e) => {
    e.preventDefault();
    dropZone.style.borderColor = '#2d7a4a';
    dropZone.style.backgroundColor = '#f8f9fa';
});

dropZone.addEventListener('dragleave', () => {
    dropZone.style.borderColor = '#dee2e6';
    dropZone.style.backgroundColor = 'white';
});

dropZone.addEventListener('drop', (e) => {
    e.preventDefault();
    dropZone.style.borderColor = '#dee2e6';
    addMediaFiles(Array.from(e.dataTransfer.files));
});

mediaInput.addEventListener('change', () => addMediaFiles(Array.from(mediaInput.files)));

const ALLOWED_MEDIA_EXT = new Set(['jpg', 'jpeg', 'jpe', 'jfif', 'png', 'webp', 'gif', 'avif', 'bmp', 'heic', 'heif', 'tif', 'tiff', 'mp4', 'mov', 'webm', 'ogg', 'avi', 'mkv', 'wmv', 'm4v', '3gp', 'doc', 'docx', 'pdf', 'txt']);
const PREVIEWABLE_IMAGE_EXT = new Set(['jpg', 'jpeg', 'jpe', 'jfif', 'png', 'webp', 'gif', 'avif', 'bmp']);
const PREVIEWABLE_VIDEO_EXT = new Set(['mp4', 'mov', 'webm', 'ogg', 'avi', 'mkv', 'wmv', 'm4v', '3gp']);
const MAX_MEDIA_BYTES = 50 * 1024 * 1024;
const MAX_MEDIA_TOTAL_BYTES = 100 * 1024 * 1024;
const MAX_MEDIA_FILES = 10;

function setMediaMessage(text, kind = 'muted') {
    mediaUploadMessage.className = `form-text mt-2 text-${kind}`;
    mediaUploadMessage.textContent = text;
}

function syncMediaInput() {
    const dataTransfer = new DataTransfer();
    selectedMediaFiles.forEach((file) => dataTransfer.items.add(file));
    mediaInput.files = dataTransfer.files;
}

function addMediaFiles(filesToAdd) {
    const additions = filesToAdd.filter((file) => !selectedMediaFiles.some((selected) =>
        selected.name === file.name
        && selected.size === file.size
        && selected.lastModified === file.lastModified
    ));

    for (const file of additions) {
        if (!ALLOWED_MEDIA_EXT.has(fileExtension(file.name))) {
            setMediaMessage(`Unsupported file type: ${file.name}`, 'danger');
            syncMediaInput();
            return;
        }
        if (file.size > MAX_MEDIA_BYTES) {
            setMediaMessage(`${file.name} exceeds the 50 MB per-file limit.`, 'danger');
            syncMediaInput();
            return;
        }
    }

    const candidate = [...selectedMediaFiles, ...additions];
    const totalBytes = candidate.reduce((total, file) => total + file.size, 0);
    if (candidate.length > MAX_MEDIA_FILES) {
        setMediaMessage(`You can attach up to ${MAX_MEDIA_FILES} files. Remove a file before adding more.`, 'danger');
        syncMediaInput();
        return;
    }
    if (totalBytes > MAX_MEDIA_TOTAL_BYTES) {
        setMediaMessage('Attachments cannot exceed 100 MB total. Remove a file before adding more.', 'danger');
        syncMediaInput();
        return;
    }

    selectedMediaFiles = candidate;
    syncMediaInput();
    updateMediaPreview();
    setMediaMessage(
        selectedMediaFiles.length
            ? `${selectedMediaFiles.length} file${selectedMediaFiles.length === 1 ? '' : 's'} selected (${formatBytes(totalBytes)} of 100 MB).`
            : 'No files selected.',
        'muted'
    );
}

function fileExtension(name) {
    const i = name.lastIndexOf('.');
    return i === -1 ? '' : name.slice(i + 1).toLowerCase();
}

function formatBytes(n) {
    if (n < 1024) return n + ' B';
    if (n < 1024 * 1024) return (n / 1024).toFixed(1) + ' KB';
    return (n / (1024 * 1024)).toFixed(1) + ' MB';
}

function escapeHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function updateMediaPreview() {
    mediaPreviewObjectUrls.forEach((url) => URL.revokeObjectURL(url));
    mediaPreviewObjectUrls = [];
    mediaPreview.innerHTML = '';
    const files = selectedMediaFiles;
    
    if (files.length === 0) return;

    const preview = document.createElement('div');
    preview.className = 'row g-2';
    
    Array.from(files).forEach((file, index) => {
        const col = document.createElement('div');
        col.className = 'col-md-3';
        const ext = fileExtension(file.name);

        const removeBtn = `
            <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-1 z-3" onclick="removeMedia(${index})">
                <i class="fas fa-times"></i>
            </button>`;

        if (PREVIEWABLE_IMAGE_EXT.has(ext)) {
            const objectUrl = URL.createObjectURL(file);
            mediaPreviewObjectUrls.push(objectUrl);
            col.innerHTML = `
                <div class="position-relative border rounded overflow-hidden bg-light" style="height: 120px;">
                    <img src="${objectUrl}" class="img-fluid w-100 h-100" style="object-fit: cover;" alt="${escapeHtml(file.name)}">
                    ${removeBtn}
                </div>
                <small class="text-muted text-truncate d-block mt-1" title="${escapeHtml(file.name)}">${escapeHtml(file.name)} (${formatBytes(file.size)})</small>`;
        } else if (PREVIEWABLE_VIDEO_EXT.has(ext)) {
            const blobUrl = URL.createObjectURL(file);
            mediaPreviewObjectUrls.push(blobUrl);
            col.innerHTML = `
                <div class="position-relative border rounded overflow-hidden bg-dark d-flex align-items-center justify-content-center" style="height: 120px;">
                    <video src="${blobUrl}" preload="metadata" style="max-height: 120px; max-width: 100%; object-fit: contain;"></video>
                    <span class="position-absolute bottom-0 start-0 m-1 badge bg-dark bg-opacity-75"><i class="fas fa-video me-1"></i>${ext.toUpperCase()}</span>
                    ${removeBtn}
                </div>
                <small class="text-muted text-truncate d-block mt-1" title="${escapeHtml(file.name)}">${escapeHtml(file.name)} (${formatBytes(file.size)})</small>`;
        } else {
            col.innerHTML = `
                <div class="position-relative border rounded p-2 bg-light d-flex flex-column justify-content-center" style="height: 120px;">
                    <i class="fas fa-file-alt text-primary fs-3 text-center mb-1"></i>
                    <small class="text-truncate text-center d-block" title="${escapeHtml(file.name)}">${escapeHtml(file.name)}</small>
                    <small class="text-muted text-center">${ext.toUpperCase()} · ${formatBytes(file.size)}</small>
                    ${removeBtn}
                </div>`;
        }
        preview.appendChild(col);
    });
    
    mediaPreview.appendChild(preview);
}

function removeMedia(index) {
    selectedMediaFiles.splice(index, 1);
    syncMediaInput();
    updateMediaPreview();
    const totalBytes = selectedMediaFiles.reduce((total, file) => total + file.size, 0);
    setMediaMessage(
        selectedMediaFiles.length
            ? `${selectedMediaFiles.length} file${selectedMediaFiles.length === 1 ? '' : 's'} selected (${formatBytes(totalBytes)} of 100 MB).`
            : 'No files selected.',
        'muted'
    );
}

const submissionFeedback = document.getElementById('submissionFeedback');
let submissionFeedbackTimer;

function clearSubmissionFeedback() {
    window.clearTimeout(submissionFeedbackTimer);
    submissionFeedback.className = 'alert d-none mb-3';
    submissionFeedback.replaceChildren();
}

function showSubmissionFeedback(kind, title, text, timeout = 10000) {
    clearSubmissionFeedback();
    submissionFeedback.className = `alert alert-${kind} alert-dismissible fade show mb-3`;

    const icon = document.createElement('i');
    icon.className = kind === 'success'
        ? 'fas fa-check-circle me-2'
        : kind === 'danger'
            ? 'fas fa-ban me-2'
            : 'fas fa-exclamation-triangle me-2';
    icon.setAttribute('aria-hidden', 'true');

    const heading = document.createElement('strong');
    heading.textContent = title;

    const message = document.createElement('p');
    message.className = 'mb-0 mt-1';
    message.textContent = text;

    const closeButton = document.createElement('button');
    closeButton.type = 'button';
    closeButton.className = 'btn-close';
    closeButton.setAttribute('aria-label', 'Dismiss message');
    closeButton.addEventListener('click', clearSubmissionFeedback);

    submissionFeedback.append(icon, heading, message, closeButton);
    submissionFeedback.scrollIntoView({ behavior: 'smooth', block: 'center' });

    submissionFeedbackTimer = window.setTimeout(clearSubmissionFeedback, timeout);
}

document.getElementById('submissionForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    clearSubmissionFeedback();
    
    const form = e.target;
    const formData = new FormData(form);
    const linkInputs = Array.from(form.querySelectorAll('input[name="links[]"]'));
    formData.delete('links[]');
    linkInputs
        .map((input) => input.value.trim())
        .filter(Boolean)
        .forEach((link) => formData.append('links[]', link));

    const mediaFiles = selectedMediaFiles;
    if (mediaFiles.length === 0) formData.delete('media[]');
    for (const f of mediaFiles) {
        const ext = fileExtension(f.name);
        if (!ALLOWED_MEDIA_EXT.has(ext)) {
            showSubmissionFeedback('danger', 'Unsupported file', 'Choose a supported picture, video, or document. Rejected: ' + f.name);
            return;
        }
        if (f.size > MAX_MEDIA_BYTES) {
            showSubmissionFeedback('danger', 'File is too large', 'Each attachment must be 50 MB or smaller. Too large: ' + f.name + ' (' + formatBytes(f.size) + ')');
            return;
        }
    }
    
    const submitBtn = form.querySelector('button[type="submit"]');
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';
    
    try {
        const response = await fetch('/api/submissions', {
            method: 'POST',
            body: formData,
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || document.querySelector('input[name="_token"]')?.value
            }
        });
        
        const responseBody = await response.text();
        let data = {};
        try {
            data = responseBody ? JSON.parse(responseBody) : {};
        } catch {
            data = {};
        }
        
        if (response.ok && data.success) {
            showSubmissionFeedback('success', 'Submission received', 'Your content has been sent to the selected team for review.', 3000);

            form.reset();
            selectedMediaFiles = [];
            mediaInput.value = '';
            updateMediaPreview();
            setMediaMessage('You can choose files more than once; each selection will be added to the list below.');
            updateContentTypeFields();

            setTimeout(() => {
                window.location.href = "{{ route(auth()->user()->isDepartment() ? 'dashboard' : 'org.dashboard') }}";
            }, 2200);
        } else {
            const isDuplicate = data.error === 'DuplicateContentDetected';
            const validationMessage = data.errors ? Object.values(data.errors).flat().join(' ') : '';
            const message = response.status === 413
                ? 'The upload exceeds the server request-size limit. Reduce the attachment size or increase the PHP and web-server upload limits.'
                : validationMessage || data.reason || data.message || 'The server returned an invalid response. Your submission was not confirmed.';
            showSubmissionFeedback(
                isDuplicate ? 'danger' : 'warning',
                isDuplicate ? 'Submission needs revision' : 'Could not submit',
                message
            );

            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fas fa-paper-plane"></i> Submit for Review';
        }
    } catch (error) {
        showSubmissionFeedback('danger', 'Connection error', 'Could not reach the server. Check your connection and try again.');
        submitBtn.disabled = false;
        submitBtn.innerHTML = '<i class="fas fa-paper-plane"></i> Submit for Review';
    }
});
</script>

@endsection
