<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountVerificationDocumentController extends Controller
{
    public function show(User $user): StreamedResponse
    {
        abort_unless($user->role === 'org' && $user->account_status === 'pending', 404);
        abort_if(! $user->verification_document_path, 404);

        $path = $user->verification_document_path;
        $diskName = $user->verification_document_disk ?: 'local';
        $allowedPaths = $diskName === 'supabase'
            ? str_starts_with($path, 'registration/')
            : in_array($diskName, ['local'], true)
                && (str_starts_with($path, 'registration/') || str_starts_with($path, 'account-verification/'));
        abort_unless($allowedPaths && ! str_contains($path, '..'), 404);

        $disk = Storage::disk($diskName);
        abort_unless($disk->exists($path), 404);

        $mimeType = $disk->mimeType($path);
        abort_unless(in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
