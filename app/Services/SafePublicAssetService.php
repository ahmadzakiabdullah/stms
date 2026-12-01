<?php

namespace App\Services;

use enshrined\svgSanitize\Sanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SafePublicAssetService
{
    /** Raster formats that may be stored as-is. Anything else is rejected or sanitized as SVG. */
    private const RASTER_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'ico'];

    public function store(UploadedFile $file, string $directory, string $field): string
    {
        return Storage::disk('public')->url($this->storePath($file, $directory, $field));
    }

    /**
     * Store an uploaded image on the public disk and return its disk path.
     *
     * Whether a file is SVG is decided from its content as well as its name:
     * an SVG renamed to .png is still sanitized, because browsers render it
     * as SVG when it is served back from our origin.
     */
    public function storePath(UploadedFile $file, string $directory, string $field): string
    {
        $temporaryPath = $file->getPathname();

        if ($temporaryPath === '' || ! is_readable($temporaryPath)) {
            throw ValidationException::withMessages([$field => 'The uploaded file could not be read.']);
        }

        $directory = trim($directory, '/');

        if ($this->isSvg($file, $temporaryPath)) {
            $source = file_get_contents($temporaryPath);

            try {
                $contents = is_string($source) ? (new Sanitizer)->sanitize($source) : false;
            } catch (\Throwable) {
                $contents = false;
            }

            if (! is_string($contents) || trim($contents) === '') {
                throw ValidationException::withMessages([$field => 'The SVG contains unsafe or invalid content.']);
            }

            $path = $directory.'/'.Str::uuid().'.svg';
            $stored = Storage::disk('public')->put($path, $contents);
        } else {
            $extension = strtolower((string) $file->extension());

            if (! in_array($extension, self::RASTER_EXTENSIONS, true)) {
                throw ValidationException::withMessages([$field => 'The uploaded file is not a supported image.']);
            }

            $path = $directory.'/'.Str::uuid().'.'.$extension;
            $stream = fopen($temporaryPath, 'rb');

            try {
                $stored = is_resource($stream) && Storage::disk('public')->writeStream($path, $stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }

        if (! $stored) {
            throw ValidationException::withMessages([$field => 'The uploaded file could not be stored.']);
        }

        return $path;
    }

    private function isSvg(UploadedFile $file, string $temporaryPath): bool
    {
        if (strtolower($file->getClientOriginalExtension()) === 'svg'
            || strtolower((string) $file->extension()) === 'svg'
            || str_contains(strtolower((string) $file->getMimeType()), 'svg')) {
            return true;
        }

        // Fall back to sniffing: any XML/markup document is treated as SVG so it is sanitized.
        $head = @file_get_contents($temporaryPath, false, null, 0, 1024);
        $head = is_string($head) ? ltrim($head, "\xEF\xBB\xBF \t\r\n") : '';

        return str_starts_with($head, '<') && str_contains(strtolower($head), '<svg');
    }
}
