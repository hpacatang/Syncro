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

        $disk = Storage::disk('local');
        $path = $user->verification_document_path;
        abort_unless(str_starts_with($path, 'account-verification/') && ! str_contains($path, '..'), 404);
        abort_unless($disk->exists($path), 404);

        $mimeType = $disk->mimeType($path);
        abort_unless(in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
