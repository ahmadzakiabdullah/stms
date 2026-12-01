<?php

namespace App\Http\Controllers;

use App\Imports\SquadMembersImport;
use App\Models\EventParticipant;
use App\Models\SquadMember;
use App\Services\FacultyDashboardService;
use App\Services\RegistrationWindowService;
use App\Services\SquadQuotaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;

class FacultyDashboardController extends Controller
{
    public function registrations(FacultyDashboardService $facultyDashboard): Response
    {
        $this->authorizeFacultyRepresentative();

        return Inertia::render('Faculty/Registrations', $facultyDashboard->dataFor(Auth::user()));
    }

    public function storeSquad(Request $request, SquadQuotaService $quotaService, RegistrationWindowService $registrationWindow): RedirectResponse
    {
        $this->authorizeFacultyRepresentative();

        $validated = $request->validate([
            'event_participant_id' => ['required', 'uuid', 'exists:event_participants,id'],
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', 'in:athlete_male,athlete_female,assistant_manager,manager,coach,physio'],
            'matrix_no' => ['required', 'string', 'max:20'],
            'identification_no' => ['nullable', 'string', 'max:20'],
            'phone' => ['nullable', 'string', 'max:20'],
        ]);

        $ep = EventParticipant::with('event.sportCategory')->findOrFail($validated['event_participant_id']);

        if ($ep->participant_id !== Auth::user()->participant_id) {
            abort(403, 'Unauthorized action.');
        }

        if ($ep->status !== 'confirmed') {
            return redirect()->route('faculty.registrations')
                ->with('error', 'Only confirmed registrations can add squad members.');
        }

        if (! $registrationWindow->isSquadRegistrationOpen($ep)) {
            return redirect()->route('faculty.registrations')
                ->with('error', 'Officials and athlete registration is not currently open.');
        }

        $isOfficial = in_array($validated['role'], ['assistant_manager', 'manager', 'coach', 'physio'], true);
        if ($isOfficial && blank($validated['phone'])) {
            return redirect()->route('faculty.registrations')
                ->with('error', 'Officials must provide a phone number.');
        }

        if (! $isOfficial && ! $ep->squadMembers()->whereIn('role', ['assistant_manager', 'manager', 'coach', 'physio'])->exists()) {
            return redirect()->route('faculty.registrations')
                ->with('error', 'Add officials before athletes.');
        }

        $quotaError = $quotaService->validateAddition($ep, $validated['role']);
        if ($quotaError) {
            return redirect()->route('faculty.registrations')
                ->with('error', $quotaError);
        }

        SquadMember::create([
            'event_participant_id' => $ep->id,
            'organization_id' => $ep->event?->organization_id ?? Auth::user()->organization_id,
            'name' => $validated['name'],
            'matrix_no' => $validated['matrix_no'],
            'role' => $validated['role'],
            'identification_no' => $validated['identification_no'],
            'phone' => $validated['phone'],
        ]);

        return redirect()->route('faculty.registrations')
            ->with('success', 'Squad member added.');
    }

    public function destroySquad(SquadMember $squadMember, RegistrationWindowService $registrationWindow): RedirectResponse
    {
        $this->authorizeFacultyRepresentative();

        $squadMember->load('eventParticipant.event');
        if ($squadMember->eventParticipant?->participant_id !== Auth::user()->participant_id) {
            abort(403, 'Unauthorized action.');
        }

        if (! $registrationWindow->isSquadRegistrationOpen($squadMember->eventParticipant)) {
            return redirect()->route('faculty.registrations')
                ->with('error', 'Officials and athlete registration is not currently open.');
        }

        $squadMember->delete();

        return redirect()->route('faculty.registrations')
            ->with('success', 'Squad member removed.');
    }

    public function importSquad(Request $request, RegistrationWindowService $registrationWindow): RedirectResponse
    {
        $this->authorizeFacultyRepresentative();

        $validated = $request->validate([
            'event_participant_id' => ['required', 'uuid', 'exists:event_participants,id'],
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:2048'],
        ]);

        $ep = EventParticipant::with('event.sportCategory')->findOrFail($validated['event_participant_id']);

        if ($ep->participant_id !== Auth::user()->participant_id) {
            abort(403, 'Unauthorized action.');
        }

        if ($ep->status !== 'confirmed') {
            return redirect()->route('faculty.registrations')
                ->with('error', 'Only confirmed registrations can add squad members.');
        }

        if (! $registrationWindow->isSquadRegistrationOpen($ep)) {
            return redirect()->route('faculty.registrations')
                ->with('error', 'Officials and athlete registration is not currently open.');
        }

        // Persist the upload first and import from the stored copy: importing
        // straight from the UploadedFile fails on the Windows/IIS host with
        // "Path must not be empty" (empty temp path).
        $upload = $request->file('file');
        $extension = strtolower((string) $upload->getClientOriginalExtension());
        if (! in_array($extension, ['xlsx', 'xls', 'csv'], true)) {
            $extension = $upload->extension() === 'xls' ? 'xls' : ($upload->extension() === 'csv' ? 'csv' : 'xlsx');
        }
        $storedPath = null;

        try {
            $storedPath = $upload->storeAs('imports/squad', Str::uuid()->toString().'.'.$extension, 'local');
            if (! is_string($storedPath) || $storedPath === '') {
                throw new \RuntimeException('The uploaded squad file could not be stored.');
            }

            Excel::import(
                new SquadMembersImport($ep, $ep->event?->organization_id ?? Auth::user()->organization_id),
                $storedPath,
                'local',
            );

            return redirect()->route('faculty.registrations')
                ->with('success', 'Squad members imported successfully.');
        } catch (ValidationException $e) {
            return redirect()->back()
                ->withErrors($e->errors());
        } catch (\Throwable $e) {
            Log::error('Squad import failed', [
                'error' => $e->getMessage(),
                'exception' => $e::class,
                'user_id' => Auth::id(),
                'event_participant_id' => $ep->id,
                'original_name' => $upload->getClientOriginalName(),
                'stored_path' => $storedPath,
            ]);

            return redirect()->route('faculty.registrations')
                ->with('error', 'Failed to import the squad file. Please check the file uses the template format and try again.');
        } finally {
            if (is_string($storedPath) && $storedPath !== '') {
                try {
                    Storage::disk('local')->delete($storedPath);
                } catch (\Throwable) {
                    // Best-effort cleanup of the temporary import copy.
                }
            }
        }
    }

    public function downloadTemplate()
    {
        $this->authorizeFacultyRepresentative();

        $headers = ['name', 'role', 'matrix_no', 'ic_passport', 'phone'];
        $example = [
            ['Ahmad bin Jamal', 'manager', 'B062310003', '', '019-8765432'],
            ['Ali bin Ahmad', 'athlete_male', 'B062310001', '010203-10-1234', '012-3456789'],
            ['Siti binti Ali', 'athlete_female', 'B062310002', '020304-10-5678', '012-9876543'],
        ];

        return response()->streamDownload(function () use ($headers, $example) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $headers);
            foreach ($example as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, 'squad-template.csv', ['Content-Type' => 'text/csv']);
    }

    private function authorizeFacultyRepresentative(): void
    {
        $user = Auth::user();

        abort_unless(
            $user
            && $user->hasRole('faculty-representative')
            && filled($user->participant_id),
            403,
            'Faculty representative access is required.',
        );
    }
}
