<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Organization;
use App\Models\Session;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

/**
 * The public side of certificates: an athlete finds their own certificates
 * with matrix and IC number, and anyone can check a verification code.
 *
 * Guests have no tenant context, so every query here names the public
 * organization explicitly.
 */
class CertificateLookupService
{
    public function __construct(private readonly CertificateService $certificates) {}

    /** The session whose certificates the public may look up, or null when lookup is closed. */
    public function openSession(): ?Session
    {
        $session = $this->publicSession();
        if (! $session) {
            return null;
        }

        $open = CertificateTemplate::query()
            ->where('session_id', $session->id)
            ->where('public_lookup_enabled', true)
            ->exists();

        return $open ? $session : null;
    }

    /**
     * Valid certificates whose holder matches both numbers. A wrong pair
     * returns nothing, the same as an unknown one.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function find(Session $session, string $matrixNo, string $identificationNo): Collection
    {
        $matrixNo = $this->certificates->normalise($matrixNo);
        $identificationNo = $this->certificates->normalise($identificationNo);
        if ($matrixNo === '' || $identificationNo === '') {
            return collect();
        }

        $minutes = (int) config('certificates.download_link_minutes', 30);

        return Certificate::query()
            ->where('organization_id', $session->organization_id)
            ->where('session_id', $session->id)
            ->whereNull('revoked_at')
            ->where('recipient_matrix_no', $matrixNo)
            ->with(['squadMember' => fn ($query) => $query->select(['id', 'identification_no'])])
            ->orderBy('event_name')
            ->orderBy('type')
            ->get()
            ->filter(fn (Certificate $certificate) => $certificate->squadMember?->identification_no !== null
                && hash_equals($this->certificates->normalise($certificate->squadMember->identification_no), $identificationNo))
            ->map(fn (Certificate $certificate) => [
                'id' => $certificate->id,
                'type' => $certificate->type,
                'title' => $this->certificates->title($certificate->type, app()->getLocale()),
                'rank_label' => $this->certificates->rankLabel($certificate->rank, app()->getLocale()),
                'event' => $certificate->event_name,
                'event_ms' => $certificate->event_name_ms,
                'sport' => $certificate->sport_name,
                'sport_ms' => $certificate->sport_name_ms,
                'serial_no' => $certificate->serial_no,
                'download_url' => URL::temporarySignedRoute('public.certificates.download', now()->addMinutes($minutes), ['certificate' => $certificate->id], absolute: false),
            ])
            ->values();
    }

    public function findForDownload(string $certificateId): ?Certificate
    {
        $session = $this->openSession();
        if (! $session) {
            return null;
        }

        return Certificate::query()
            ->whereKey($certificateId)
            ->where('organization_id', $session->organization_id)
            ->where('session_id', $session->id)
            ->whereNull('revoked_at')
            ->first();
    }

    public function templateFor(Certificate $certificate): ?CertificateTemplate
    {
        return CertificateTemplate::query()->where('session_id', $certificate->session_id)->first();
    }

    /**
     * What the verification page may show: enough to match a printed
     * certificate, without the matrix number.
     */
    public function verify(string $code): ?array
    {
        $organizationId = $this->publicOrganizationId();
        $code = $this->certificates->normalise($code);
        if (! $organizationId || $code === '') {
            return null;
        }

        $certificate = Certificate::query()
            ->where('organization_id', $organizationId)
            ->where('verification_code', $code)
            ->first();

        if (! $certificate) {
            return null;
        }

        return [
            'valid' => ! $certificate->isRevoked(),
            'serial_no' => $certificate->serial_no,
            'code' => $certificate->verification_code,
            'title' => $this->certificates->title($certificate->type, app()->getLocale()),
            'recipient_name' => $certificate->recipient_name,
            'faculty' => $certificate->faculty_name,
            'faculty_ms' => $certificate->faculty_name_ms,
            'event' => $certificate->event_name,
            'event_ms' => $certificate->event_name_ms,
            'sport' => $certificate->sport_name,
            'sport_ms' => $certificate->sport_name_ms,
            'rank_label' => $this->certificates->rankLabel($certificate->rank, app()->getLocale()),
            'session' => $certificate->session_name,
            'issued_at' => $certificate->issued_at->toIso8601String(),
            'revoked_at' => $certificate->revoked_at?->toIso8601String(),
        ];
    }

    private function publicOrganizationId(): ?string
    {
        $slug = config('app.public_org_slug');

        return $slug ? Organization::query()->active()->where('slug', $slug)->value('id') : null;
    }

    /** The same session the public portal shows. */
    private function publicSession(): ?Session
    {
        $organizationId = $this->publicOrganizationId();
        if (! $organizationId) {
            return null;
        }

        return Session::query()
            ->where('organization_id', $organizationId)
            ->active()
            ->orderByDesc('start_date')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
    }
}
