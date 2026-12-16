<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'profile_name',
        'profile_photo_path',
        'verification_document_path',
        'verification_document_disk',
        'email',
        'password',
        'role',
        'account_status',
        'department_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function uploadedMedia(): HasMany
    {
        return $this->hasMany(Media::class, 'uploaded_by');
    }

    public function aiKeys(): HasMany
    {
        return $this->hasMany(AIKey::class);
    }

    public function notifications(): MorphMany
    {
        return $this->morphMany(Notification::class, 'notifiable')->latest();
    }

    public function unreadNotifications(): MorphMany
    {
        return $this->notifications()->whereNull('read_at');
    }

    public function organizations(): HasMany
    {
        return $this->hasMany(User::class, 'department_id', 'department_id')
            ->where('role', 'org');
    }


    public function displayName(): string
    {
        return $this->profile_name ?: $this->name;
    }

    public function profilePhotoUrl(): ?string
    {
        return $this->profile_photo_path
            ? \App\Support\SubmissionMedia::url($this->profile_photo_path)
            : null;
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            'super_admin' => 'Super Admin',
            'admin' => 'Admin',
            'pair' => 'PAIR',
            'department' => 'Department Account',
            'org' => 'Student',
            default => ucfirst((string) $this->role),
        };
    }

    public static function departments()
    {
        return static::query()
            ->where('role', 'department')
            ->orderBy('profile_name')
            ->orderBy('name');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin' || $this->role === 'super_admin';
    }

    public function isPair(): bool
    {
        return $this->role === 'pair';
    }

    public function isDepartment(): bool
    {
        return $this->role === 'department';
    }

    public function isOrg(): bool
    {
        return $this->role === 'org';
    }

    public function canSubmitPosts(): bool
    {
        return $this->isOrg() || $this->isDepartment();
    }

    public function isStaffReviewer(): bool
    {
        return $this->isAdmin() || $this->isPair() || $this->isDepartment();
    }

    public function homeRoute(): string
    {
        if ($this->isSuperAdmin()) {
            return 'dashboard';
        }

        if ($this->isStaffReviewer()) {
            return 'dashboard';
        }

        if ($this->isOrg()) {
            return 'org.dashboard';
        }

        return 'dashboard';
    }
}
