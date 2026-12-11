<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\CertificateTemplate;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders certificates as an A4 landscape PDF on request. Nothing is stored:
 * the certificate row holds everything the page prints.
 */
class CertificatePdfService
{
    public function __construct(private readonly CertificateService $certificates) {}

    /**
     * @param  Collection<int, Certificate>  $certificates  all from one session
     */
    public function download(Collection $certificates, CertificateTemplate $template, string $filename): Response
    {
        $pages = $certificates->map(function (Certificate $certificate) {
            $verifyUrl = route('public.certificates.verify', $certificate->verification_code);

            return [
                'title' => $this->certificates->title($certificate->type),
                'name' => $certificate->recipient_name,
                'matrix_no' => $certificate->recipient_matrix_no,
                'role' => $this->certificates->roleLabel($certificate->recipient_role),
                'faculty' => $certificate->faculty_name_ms ?: $certificate->faculty_name,
                'event' => $certificate->event_name_ms ?: $certificate->event_name,
                'sport' => $certificate->sport_name_ms ?: $certificate->sport_name,
                'session' => $certificate->session_name,
                'is_achievement' => $certificate->type === Certificate::TYPE_ACHIEVEMENT,
                'rank' => $this->certificates->rankLabel($certificate->rank),
                'serial_no' => $certificate->serial_no,
                'code' => $certificate->verification_code,
                'verify_url' => $verifyUrl,
                'qr' => $this->qr($verifyUrl),
                'issued_on' => $certificate->issued_at->locale('ms')->translatedFormat('j F Y'),
                'revoked' => $certificate->isRevoked(),
            ];
        })->values();

        return Pdf::loadView('certificates.pdf', [
            'pages' => $pages,
            'background' => $this->dataUri($template->background_path),
            'signature' => $this->dataUri($template->signature_path),
            'signatory_name' => $template->signatory_name,
            'signatory_title' => $template->signatory_title,
        ])->setOption('isFontSubsettingEnabled', true)->setPaper('a4', 'landscape')->download($filename);
    }

    /**
     * The verification link as an SVG QR code data URI. SVG needs no GD or
     * Imagick on the server, and dompdf draws it as vectors.
     */
    private function qr(string $url): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 1,
            'outputBase64' => true,
            'svgAddXmlHeader' => true,
            'drawLightModules' => false,
        ]);

        return (new QRCode($options))->render($url);
    }

    /** Images go in as data URIs so dompdf never needs file or network access. */
    private function dataUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        $mime = Storage::disk('local')->mimeType($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode((string) Storage::disk('local')->get($path));
    }
}
