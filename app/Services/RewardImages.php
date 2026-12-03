<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class RewardImages
{
    public const FILE_PATTERN = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(?:jpg|png|webp)';

    private const DIRECTORY = 'reward-images';

    public function store(UploadedFile $upload): string
    {
        $image = @getimagesize($upload->getPathname());
        $extension = strtolower($upload->getClientOriginalExtension());
        $detected = match ($image[2] ?? null) {
            IMAGETYPE_JPEG => in_array($extension, ['jpeg', 'jpg'], true) ? 'jpg' : null,
            IMAGETYPE_PNG => $extension === 'png' ? 'png' : null,
            IMAGETYPE_WEBP => $extension === 'webp' ? 'webp' : null,
            default => null,
        };

        if ($detected === null) {
            throw ValidationException::withMessages(['image' => 'The image contents must match its JPEG, PNG, or WebP extension.']);
        }

        $filename = Str::uuid().'.'.$detected;
        $path = Storage::disk('public')->putFileAs(self::DIRECTORY, $upload, $filename);
        if ($path === false) {
            $this->delete(self::DIRECTORY.'/'.$filename);
            throw ValidationException::withMessages(['image' => 'The reward image could not be saved.']);
        }

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path !== null && preg_match('#\A'.self::DIRECTORY.'/'.self::FILE_PATTERN.'\z#D', $path) === 1) {
            Storage::disk('public')->delete($path);
        }
    }

    public function response(string $filename): StreamedResponse
    {
        abort_unless(preg_match('#\A'.self::FILE_PATTERN.'\z#D', $filename) === 1, 404);
        $disk = Storage::disk('public');
        $path = self::DIRECTORY.'/'.$filename;
        abort_unless($disk->exists($path), 404);

        $mime = match (pathinfo($filename, PATHINFO_EXTENSION)) {
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        };

        return $disk->response($path, $filename, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
