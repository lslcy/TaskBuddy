<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use ZipArchive;

class AcademicAttachment implements ValidationRule
{
    private const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    private ?string $detectedMimeType = null;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $this->detectedMimeType = $value instanceof UploadedFile ? $this->detectType($value) : null;

        if ($this->detectedMimeType === null) {
            $fail('Upload a valid PDF, DOCX, JPG, PNG, or TXT file with its matching extension.');
        }
    }

    public function mimeType(): ?string
    {
        return $this->detectedMimeType;
    }

    private function detectType(UploadedFile $file): ?string
    {
        $mime = $file->getMimeType();

        return match (strtolower($file->getClientOriginalExtension())) {
            'pdf' => $mime === 'application/pdf' ? $mime : null,
            'jpg', 'jpeg' => $mime === 'image/jpeg' ? $mime : null,
            'png' => $mime === 'image/png' ? $mime : null,
            'txt' => $mime === 'text/plain' ? $mime : null,
            'docx' => in_array($mime, [self::DOCX, 'application/zip', 'application/x-zip-compressed'], true)
                && $this->isWordDocument($file) ? self::DOCX : null,
            default => null,
        };
    }

    private function isWordDocument(UploadedFile $file): bool
    {
        $archive = new ZipArchive;
        if ($archive->open($file->getPathname(), ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            $types = $archive->getFromName('[Content_Types].xml', 65536);

            return is_string($types)
                && str_contains($types, self::DOCX.'.main+xml')
                && $archive->locateName('word/document.xml') !== false
                && $archive->locateName('word/vbaProject.bin', ZipArchive::FL_NOCASE) === false;
        } finally {
            $archive->close();
        }
    }
}
