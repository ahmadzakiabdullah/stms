<?php

namespace App\Http\Controllers;

use App\Actions\Certificates\UpdateCertificateTemplate;
use App\Http\Requests\Certificate\RevokeCertificateRequest;
use App\Http\Requests\Certificate\UpdateCertificateTemplateRequest;
use App\Models\Certificate;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Session;
use App\Services\CertificateIndexService;
use App\Services\CertificatePdfService;
use App\Services\CertificateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class CertificateController extends Controller
{
    public function index(Request $request, CertificateIndexService $service): Response
    {
        Gate::authorize('view-certificates');

        return Inertia::render('Certificates/Index', $service->index($request->user(), $request->only('session_id')));
    }

    public function updateTemplate(UpdateCertificateTemplateRequest $request, UpdateCertificateTemplate $action): RedirectResponse
    {
        $session = Session::query()->findOrFail($request->validated('session_id'));
        $action->handle($session, $request->validated(), $request->file('background'), $request->file('signature'));

        return redirect()->back()->with('success', __('Certificate template saved.'));
    }

    public function show(Request $request, Event $event, CertificateIndexService $service): Response
    {
        Gate::authorize('view-event-certificates', $event);

        return Inertia::render('Certificates/Event', $service->event($request->user(), $event));
    }

    public function issue(Request $request, Event $event, CertificateService $certificates): RedirectResponse
    {
        Gate::authorize('issue-certificates', $event);

        try {
            $created = $certificates->issueForEvent($event, $request->user());
        } catch (\DomainException) {
            return redirect()->back()->with('error', __('Results for this event are not final yet.'));
        }

        return redirect()->back()->with('success', trans_choice(':count certificate issued.|:count certificates issued.', $created, ['count' => $created]));
    }

    public function revokeEvent(RevokeCertificateRequest $request, Event $event, CertificateService $certificates): RedirectResponse
    {
        Gate::authorize('issue-certificates', $event);
        $revoked = $certificates->revokeForEvent($event, $request->user(), $request->validated('reason'));

        return redirect()->back()->with('success', trans_choice(':count certificate revoked.|:count certificates revoked.', $revoked, ['count' => $revoked]));
    }

    public function revoke(RevokeCertificateRequest $request, Certificate $certificate, CertificateService $certificates): RedirectResponse
    {
        Gate::authorize('revoke', $certificate);
        $certificates->revoke($certificate, $request->user(), $request->validated('reason'));

        return redirect()->back()->with('success', __('Certificate revoked.'));
    }

    public function download(Certificate $certificate, CertificateService $certificates, CertificatePdfService $pdf): HttpResponse
    {
        Gate::authorize('download', $certificate);
        abort_if($certificate->isRevoked(), 404);

        $template = $certificates->templateFor($certificate->session);

        return $pdf->download(collect([$certificate]), $template, $this->filename($certificate->serial_no));
    }

    /**
     * Valid certificates of one event as a single PDF, in parts of
     * certificates.max_per_pdf. A faculty only gets its own.
     */
    public function downloadEvent(Request $request, Event $event, CertificateIndexService $index, CertificateService $certificates, CertificatePdfService $pdf): HttpResponse
    {
        Gate::authorize('view-event-certificates', $event);

        $facultyId = Gate::allows('issue-certificates', $event) ? null : $index->facultyScope($request->user());
        $perPdf = max(1, (int) config('certificates.max_per_pdf', 100));
        $part = max(1, (int) $request->query('part', 1));

        $rows = Certificate::query()
            ->where('event_id', $event->id)
            ->valid()
            ->when($facultyId, fn ($query) => $query->where('participant_id', $facultyId))
            ->orderBy('faculty_name')
            ->orderBy('recipient_name')
            ->orderBy('type')
            ->skip(($part - 1) * $perPdf)
            ->take($perPdf)
            ->get();

        abort_if($rows->isEmpty(), 404);

        $template = $certificates->templateFor($rows->first()->session);
        $name = Str::slug($event->name).($part > 1 ? '-'.$part : '');

        return $pdf->download($rows, $template, $this->filename('sijil-'.$name));
    }

    /**
     * Valid certificates of one faculty across every event of a session, as
     * one PDF in parts of certificates.max_per_pdf, ordered by sport and event.
     */
    public function downloadFaculty(Request $request, Session $session, Participant $participant, CertificateService $certificates, CertificatePdfService $pdf): HttpResponse
    {
        Gate::authorize('download-faculty-certificates', $participant);

        $perPdf = max(1, (int) config('certificates.max_per_pdf', 100));
        $part = max(1, (int) $request->query('part', 1));

        $rows = Certificate::query()
            ->where('session_id', $session->id)
            ->where('participant_id', $participant->id)
            ->valid()
            ->orderBy('sport_name')
            ->orderBy('event_name')
            ->orderBy('type')
            ->orderBy('recipient_name')
            ->skip(($part - 1) * $perPdf)
            ->take($perPdf)
            ->get();

        abort_if($rows->isEmpty(), 404);

        $name = Str::slug($participant->slug ?: $participant->name).($part > 1 ? '-'.$part : '');

        return $pdf->download($rows, $certificates->templateFor($session), $this->filename('sijil-'.$name));
    }

    private function filename(string $base): string
    {
        return Str::slug(str_replace('/', '-', $base), '-').'.pdf';
    }
}
