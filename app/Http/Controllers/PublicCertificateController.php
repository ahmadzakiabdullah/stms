<?php

namespace App\Http\Controllers;

use App\Http\Requests\Certificate\CertificateLookupRequest;
use App\Services\CertificateLookupService;
use App\Services\CertificatePdfService;
use App\Services\PublicPortalService;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class PublicCertificateController extends Controller
{
    public function index(CertificateLookupService $lookup, PublicPortalService $portal): Response
    {
        return Inertia::render('Public/Certificates', [
            ...$portal->publicContext(),
            'open' => $lookup->openSession() !== null,
            'searched' => false,
            'results' => [],
        ]);
    }

    public function lookup(CertificateLookupRequest $request, CertificateLookupService $lookup, PublicPortalService $portal): Response
    {
        $session = $lookup->openSession();

        return Inertia::render('Public/Certificates', [
            ...$portal->publicContext(),
            'open' => $session !== null,
            'searched' => $session !== null,
            'results' => $session ? $lookup->find($session, $request->validated('matrix_no'), $request->validated('identification_no')) : [],
        ]);
    }

    /** Reached only through the signed, short-lived link the lookup hands out. */
    public function download(string $certificate, CertificateLookupService $lookup, CertificatePdfService $pdf): HttpResponse
    {
        $found = $lookup->findForDownload($certificate);
        abort_unless($found, 404);

        $template = $lookup->templateFor($found);
        abort_unless($template, 404);

        return $pdf->download(collect([$found]), $template, str_replace('/', '-', $found->serial_no).'.pdf');
    }

    public function verify(CertificateLookupService $lookup, PublicPortalService $portal, ?string $code = null): Response
    {
        return Inertia::render('Public/CertificateVerify', [
            ...$portal->publicContext(),
            'code' => $code,
            'certificate' => $code ? $lookup->verify($code) : null,
        ]);
    }
}
