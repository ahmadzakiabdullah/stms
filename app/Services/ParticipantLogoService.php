<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

class ParticipantLogoService
{
    public function __construct(private readonly SafePublicAssetService $assets) {}

    public function store(UploadedFile $logo, string $field = 'logo'): string
    {
        return $this->assets->storePath($logo, 'logos', $field);
    }
}
