<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Media extends Model
{
    use HasFactory;

    protected $fillable = [
        'uploaded_by',
        'submission_id',
        'purpose',
        'storage_disk',
        'path',
        'original_name',
        'mime_type',
        'size',
    ];

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin() || $user->isPair()) {
            return $query;
        }

        if ($user->isOrg()) {
            return $query->where('uploaded_by', $user->id);
        }

        if ($user->isDepartment()) {
            return $query->where(function (Builder $mediaQuery) use ($user): void {
                $mediaQuery->where('uploaded_by', $user->id);

                if ($user->department_id) {
                    $mediaQuery->orWhereHas('uploader', function (Builder $uploaderQuery) use ($user): void {
                        $uploaderQuery->where('role', 'org')
                            ->where('department_id', $user->department_id);
                    });
                }
            });
        }

        return $query->whereRaw('1 = 0');
    }
}
