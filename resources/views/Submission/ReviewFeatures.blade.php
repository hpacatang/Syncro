@extends('layouts.app')

@section('content')
<div class="container-fluid p-4">
    <div class="mb-4">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
            <h1 class="h3 fw-bold mb-0">Review submission #{{ $submission->id }}</h1>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                @if(auth()->user()->isStaffReviewer() && !in_array($submission->workflow_status, ['rejected', 'posted'], true))
                    <a href="{{ route('dashboard.submissions.evaluate', $submission) }}" class="btn btn-primary btn-sm d-inline-flex align-items-center">
                        <i class="bi bi-magic me-1"></i> Evaluate &amp; edit
                    </a>
                @endif
                @if(auth()->user()->isStaffReviewer())
                    <a href="{{ route('dashboard.submissions.resolution-letter', $submission) }}" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center" target="_blank" rel="noopener">
                        <i class="bi bi-file-earmark-text me-1"></i> Resolution letter
                    </a>
                @endif
                <a href="{{ route(auth()->user()->isOrg() ? 'org.dashboard' : 'dashboard') }}" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center">
                    <i class="bi bi-arrow-left me-1"></i> Back to Queue
                </a>
            </div>
        </div>
        @if($submission->user)
            <div class="d-flex align-items-center flex-wrap gap-2 text-muted mb-3 small">
                <span class="d-inline-flex align-items-center">
                    <i class="bi bi-person-circle me-1 text-primary"></i><strong>Submitter:</strong>&nbsp;{{ $submission->user->displayName() }}
                </span>
                @if($submission->user->department)
                    <span class="text-muted">&bull;</span>
                    <span class="d-inline-flex align-items-center">
                        <i class="bi bi-diagram-3 me-1 text-secondary"></i>{{ $submission->user->department->displayName() }}
                    </span>
                @endif
            </div>
        @endif

        @php
            $hasPosted = (bool) $submission->posted_at;
            $metaColClass = $hasPosted ? 'col-lg-3 col-sm-6' : 'col-md-4 col-sm-12';
        @endphp
        <div class="card syncro-card-elevated border-0 mb-3 bg-light" style="border-radius: 10px;">
            <div class="card-body py-3 px-4">
                <div class="row g-3 align-items-center">
                    <div class="{{ $metaColClass }}">
                        <span class="text-muted small d-block mb-1">Submitted At:</span>
                        <div class="text-dark fw-bold d-flex align-items-center">
                            <i class="bi bi-calendar-event text-primary me-2"></i>
                            <x-formatted-date :at="$submission->created_at" format="M d, Y h:i A" />
                        </div>
                    </div>
                    <div class="{{ $metaColClass }} border-start-md ps-md-3">
                        <span class="text-muted small d-block mb-1">Desired Post Date:</span>
                        @if($submission->scheduled_post_at)
                            <div class="text-primary fw-bold d-flex align-items-center">
                                <i class="bi bi-clock-history me-2"></i>
                                <x-formatted-date :at="$submission->scheduled_post_at" format="M d, Y h:i A" />
                            </div>
                        @else
                            <div class="text-muted small d-flex align-items-center">
                                <i class="bi bi-dash-circle me-2"></i>Immediate / Not specified
                            </div>
                        @endif
                    </div>
                    @if($hasPosted)
                    <div class="{{ $metaColClass }} border-start-md ps-md-3">
                        <span class="text-muted small d-block mb-1">Published At:</span>
                        <div class="text-success fw-bold d-flex align-items-center">
                            <i class="bi bi-calendar2-check-fill me-2"></i>
                            <x-formatted-date :at="$submission->posted_at" format="M d, Y h:i A" />
                        </div>
                    </div>
                    @endif
                    <div class="{{ $metaColClass }} border-start-md ps-md-3">
                        <span class="text-muted small d-block mb-1">Review Owner:</span>
                        <div class="text-dark fw-bold d-flex align-items-center">
                            <i class="bi bi-building text-secondary me-2"></i>
                            {{ $submission->reviewOwnerLabel() }}
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <x-submission-lifecycle-tracker-card :submission="$submission" />

        @php
            $similarity = \App\Services\ContentSimilarityChecker::check(
                $submission->original_caption,
                $submission->article_title,
                $submission->id
            );
        @endphp

        @if($similarity)
            @php
                $match = $similarity['matched_submission'];
                $matchReviewRoute = auth()->user()->isOrg()
                    ? route('org.submissions.review', $match)
                    : route('dashboard.submissions.review', $match);
            @endphp
            <div class="alert {{ $similarity['should_reject'] ? 'alert-danger border-danger' : 'alert-warning border-warning' }} d-flex align-items-start gap-3 mb-3 shadow-sm">
                <i class="bi {{ $similarity['should_reject'] ? 'bi-exclamation-octagon-fill text-danger' : 'bi-shield-exclamation text-warning' }} fs-3 mt-1"></i>
                <div class="flex-grow-1">
                    <h6 class="alert-heading fw-bold mb-1">
                        {{ $similarity['should_reject'] ? 'Content Checker: High Similarity / Duplicate Detected' : 'Content Checker: Similar Post Notice' }} ({{ $similarity['percentage'] }}% Match)
                    </h6>
                    <p class="mb-2 small">{{ $similarity['reason'] }}</p>
                    <div class="small">
                        <strong>Matched Submission:</strong> #{{ $match->id }} &bull;
                        <strong>Submitter:</strong> {{ $match->user?->displayName() ?? 'Unknown' }} &bull;
                        <strong>Status:</strong> <span class="badge bg-secondary">{{ $match->workflow_status }}</span>
                        <a href="{{ $matchReviewRoute }}" class="btn btn-sm btn-outline-dark ms-2 py-0" target="_blank" rel="noopener">
                            <i class="bi bi-box-arrow-up-right me-1"></i>Open Matched #{{ $match->id }}
                        </a>
                    </div>
                </div>
            </div>
        @endif

        <x-submission-lifecycle-poll :submission-ids="(string) $submission->id" />
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card syncro-card-elevated border-0 mb-4">
                <div class="card-header bg-white border-bottom">
                    <div class="d-flex align-items-center gap-2">
                        <h5 class="mb-0 fw-bold">Submission content</h5>
                        <span class="badge bg-light text-dark border">{{ $submission->contentTypeLabel() }}</span>
                    </div>
                </div>
                <div class="card-body">
                    @if(auth()->user()->canSubmitPosts()
                        && (int) $submission->user_id === (int) auth()->id()
                        && $submission->workflow_status === 'revised')
                        <div class="alert alert-warning" role="status">
                            <strong>Revision requested.</strong>
                            Review the feedback, update your submission, and send it back to the review team.
                            @if($submission->org_review_notes)
                                <div class="mt-2"><strong>Reviewer feedback:</strong> {{ $submission->org_review_notes }}</div>
                            @endif
                        </div>
                        <form id="submitterRevisionForm">
                            @csrf
                            @if($submission->isWebsiteArticle())
                                <div class="mb-3">
                                    <label for="revisionArticleTitle" class="form-label fw-semibold">Article headline</label>
                                    <input
                                        id="revisionArticleTitle"
                                        name="article_title"
                                        type="text"
                                        class="form-control"
                                        maxlength="255"
                                        value="{{ $submission->article_title }}"
                                        required>
                                    <div class="invalid-feedback" data-error-for="article_title"></div>
                                </div>
                            @endif
                            <div class="mb-3">
                                <label for="revisionCaption" class="form-label fw-semibold">
                                    {{ $submission->isWebsiteArticle() ? 'Article body' : 'Social media post' }}
                                </label>
                                <textarea
                                    id="revisionCaption"
                                    name="original_caption"
                                    class="form-control"
                                    rows="10"
                                    maxlength="{{ $submission->isWebsiteArticle() ? \App\Models\Submission::WEBSITE_ARTICLE_CONTENT_MAX : \App\Models\Submission::SOCIAL_MEDIA_CONTENT_MAX }}"
                                    required>{{ $submission->original_caption }}</textarea>
                                <div class="invalid-feedback" data-error-for="original_caption"></div>
                            </div>
                            <div id="submitterRevisionMessage" class="small mb-2" role="status" aria-live="polite"></div>
                            <button type="submit" class="btn btn-primary" id="submitterRevisionButton">
                                <i class="bi bi-send me-1"></i> Save and resubmit
                            </button>
                        </form>
                    @else
                        @if($submission->isWebsiteArticle())
                            <h6 class="text-muted small text-uppercase">Submitted headline</h6>
                            <h4 class="mb-3">{{ $submission->article_title }}</h4>
                            <h6 class="text-muted small text-uppercase">Original article body</h6>
                        @else
                            <h6 class="text-muted small text-uppercase">Original social media post</h6>
                        @endif
                        <p class="mb-4" style="white-space: pre-line">{{ $submission->original_caption }}</p>
                    @endif
                    @if($submission->enhanced_caption && $submission->workflow_status !== 'revised')
                        <h6 class="text-muted small text-uppercase">Review team revision</h6>
                        @if($submission->isWebsiteArticle())
                            <h4 class="mb-3">{{ $submission->enhanced_title ?: $submission->article_title }}</h4>
                        @endif
                        <p class="mb-0" style="white-space: pre-line">{{ $submission->enhanced_caption }}</p>
                    @elseif(!($submission->workflow_status === 'revised'
                        && auth()->user()->canSubmitPosts()
                        && (int) $submission->user_id === (int) auth()->id()))
                        <p class="text-muted mb-0">The review team has not provided an updated draft yet.</p>
                    @endif
                </div>
            </div>

            <div class="mb-4">
                <x-submission-channel-preview :submission="$submission" />
            </div>

            <div class="card syncro-card-elevated border-0 mb-4">
                <div class="card-header bg-white border-bottom">
                    <h5 class="mb-0 fw-bold">Review team updates</h5>
                </div>
                <div class="card-body p-4">
                    <x-pair-updates :text="$submission->pair_feedback" :submission="$submission" />
                </div>
            </div>

            @if($submission->media_paths && count($submission->media_paths))
                <div class="card syncro-card-elevated border-0">
                    <div class="card-header bg-white border-bottom">
                        <h5 class="mb-0 fw-bold">Attachments</h5>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            @foreach($submission->media_paths as $path)
                                <div class="col-sm-6 col-lg-4">
                                    <x-submission-media-tile :path="$path" />
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
        </div>
        <div class="col-lg-5">
            <x-submission-status-manager :submission="$submission" />
        </div>
    </div>
</div>
@endsection

@if(auth()->user()->canSubmitPosts()
    && (int) $submission->user_id === (int) auth()->id()
    && $submission->workflow_status === 'revised')
@push('scripts')
<script>
document.getElementById('submitterRevisionForm')?.addEventListener('submit', async function (event) {
    event.preventDefault();

    const form = event.currentTarget;
    const button = document.getElementById('submitterRevisionButton');
    const message = document.getElementById('submitterRevisionMessage');
    const fields = Array.from(form.querySelectorAll('[name]'));
    fields.forEach((field) => {
        field.classList.remove('is-invalid');
        const error = form.querySelector(`[data-error-for="${field.name}"]`);
        if (error) error.textContent = '';
    });

    button.disabled = true;
    message.className = 'small mb-2 text-muted';
    message.textContent = 'Submitting your revision…';

    try {
        const response = await fetch(@json(route('api.submissions.revision', $submission)), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
            },
            body: new FormData(form)
        });
        const result = await response.json().catch(() => null);

        if (!response.ok || !result?.success) {
            if (result?.errors) {
                Object.entries(result.errors).forEach(([fieldName, errors]) => {
                    const field = form.querySelector(`[name="${fieldName}"]`);
                    const error = form.querySelector(`[data-error-for="${fieldName}"]`);
                    if (field) field.classList.add('is-invalid');
                    if (error) error.textContent = errors.join(' ');
                });
            }
            throw new Error(result?.message || 'Your revision could not be submitted. Please try again.');
        }

        message.className = 'small mb-2 text-success';
        message.textContent = result.message;
        window.setTimeout(() => window.location.reload(), 800);
    } catch (error) {
        message.className = 'small mb-2 text-danger';
        message.textContent = error.message || 'Your revision could not be submitted. Please try again.';
    } finally {
        button.disabled = false;
    }
});
</script>
@endpush
@endif
