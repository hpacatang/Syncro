<?php

namespace App\Models;

use App\Submission\Enums\SubmissionLifecycleStatus;
use App\Models\Scopes\OrgOwnedSubmissionScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Submission extends Model
{
    use HasFactory;

    public const TYPE_SOCIAL_MEDIA = 'social_media';
    public const TYPE_WEBSITE_ARTICLE = 'website_article';
    public const SOCIAL_MEDIA_CONTENT_MAX = 2200;
    public const WEBSITE_ARTICLE_CONTENT_MIN = 100;
    public const WEBSITE_ARTICLE_CONTENT_MAX = 12000;

    protected $fillable = [
        'user_id', 'review_department_id', 'submission_type', 'article_title', 'enhanced_title',
        'original_caption', 'enhanced_caption', 'links', 'media_paths', 'scheduled_post_at', 'posted_at', 'status',
        'enhanced_by', 'enhanced_at', 'workflow_status', 'org_review_notes', 'pair_feedback',
        'meta_publish_status', 'meta_post_id', 'meta_post_url', 'meta_publish_error',
        'meta_publish_attempts', 'meta_publish_attempted_at',
    ];

    protected $casts = [
        'links' => 'array',
        'media_paths' => 'array',
        'scheduled_post_at' => 'datetime',
        'posted_at' => 'datetime',
        'meta_publish_attempted_at' => 'datetime',
        'enhanced_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $appends = ['submitted_at'];

    protected static function booted(): void
    {
        static::addGlobalScope(new OrgOwnedSubmissionScope);

        static::creating(function (self $submission): void {
            $now = now();
            $submission->created_at ??= $now;
            $submission->updated_at ??= $now;
        });

        static::saved(fn () => self::invalidateDashboardStats());
        static::deleted(fn () => self::invalidateDashboardStats());
    }

    public function getSubmittedAtAttribute(): ?string
    {
        return $this->created_at?->toISOString();
    }

    private static function invalidateDashboardStats(): void
    {
        Cache::add('dashboard-stats-version', 1, now()->addYears(5));
        Cache::increment('dashboard-stats-version');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reviewDepartment()
    {
        return $this->belongsTo(Department::class, 'review_department_id');
    }

    public function reviewOwnerLabel(): string
    {
        return $this->review_department_id === null
            ? 'PAIR'
            : ($this->reviewDepartment?->displayName() ?? 'PAIR');
    }

    public function isWebsiteArticle(): bool
    {
        return $this->submission_type === self::TYPE_WEBSITE_ARTICLE;
    }

    public function contentTypeLabel(): string
    {
        return $this->isWebsiteArticle() ? 'USJR website article' : 'Social media post';
    }

    public function enhancer()
    {
        return $this->belongsTo(User::class, 'enhanced_by');
    }

    public function feedback()
    {
        return $this->hasMany(Feedback::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(Media::class);
    }

    public function lifecycle(): SubmissionLifecycleStatus
    {
        return SubmissionLifecycleStatus::fromLegacy($this->workflow_status);
    }

    public function publicationDateTime(): ?\Carbon\Carbon
    {
        return $this->posted_at ?? $this->scheduled_post_at;
    }

    public function isPublicationTimeReached(): bool
    {
        $dt = $this->publicationDateTime();
        if (! $dt) {
            return false;
        }

        return ! $dt->isFuture();
    }

    public function canEditPublicationSchedule(): bool
    {
        if (in_array($this->workflow_status, ['rejected', 'posted'], true)) {
            return false;
        }

        $dt = $this->publicationDateTime();
        if (! $dt) {
            return true;
        }

        return $dt->isFuture();
    }
}
