<?php

namespace App\Http\Controllers;

use App\Models\Submission;
use App\UserRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubmissionAttachmentController extends Controller
{
    public function __invoke(Request $request, string $submission): StreamedResponse
    {
        $user = $request->user();
        $query = $user->role === UserRole::Teacher
            ? Submission::query()->forTeacher($user)
            : Submission::query()->forStudent($user);
        $attempt = $query->findOrFail($submission);
        $filename = $attempt->attachment_path;
        $storage = Storage::disk('submissions');

        abort_unless(is_string($filename) && Str::isUuid($filename) && $storage->exists($filename), 404);

        return $storage->download($filename, $attempt->attachment_original_name, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
