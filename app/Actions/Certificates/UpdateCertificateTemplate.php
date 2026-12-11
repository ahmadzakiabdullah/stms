<?php

namespace App\Actions\Certificates;

use App\Models\CertificateTemplate;
use App\Models\Session;
use App\Services\CertificateService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Saves a session's certificate template. Images go to the private disk:
 * the signature must not be downloadable from a public URL.
 */
class UpdateCertificateTemplate
{
    public function __construct(private readonly CertificateService $certificates) {}

    public function handle(Session $session, array $data, ?UploadedFile $background, ?UploadedFile $signature): CertificateTemplate
    {
        $template = $this->certificates->templateFor($session);

        $attributes = [
            'serial_prefix' => strtoupper($data['serial_prefix']),
            'achievement_ranks' => array_values(array_unique(array_map('intval', $data['achievement_ranks'] ?? []))),
            'signatory_name' => $data['signatory_name'] ?? null,
            'signatory_title' => $data['signatory_title'] ?? null,
            'public_lookup_enabled' => (bool) $data['public_lookup_enabled'],
        ];
        sort($attributes['achievement_ranks']);

        foreach (['background' => $background, 'signature' => $signature] as $field => $file) {
            $column = $field.'_path';
            if ($file) {
                $this->deleteFile($template->{$column});
                $attributes[$column] = $file->storeAs('certificates', Str::uuid().'.'.strtolower($file->extension()), 'local');
            } elseif (! empty($data['remove_'.$field])) {
                $this->deleteFile($template->{$column});
                $attributes[$column] = null;
            }
        }

        $template->update($attributes);

        return $template;
    }

    private function deleteFile(?string $path): void
    {
        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }
}
