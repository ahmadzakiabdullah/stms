<?php

namespace App\Http\Controllers;

use App\Models\EventParticipant;
use App\Services\TeamRegistrationFormService;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TeamRegistrationFormController extends Controller
{
    public function show(EventParticipant $eventParticipant, TeamRegistrationFormService $service): Response
    {
        // The policy limits faculty representatives/deans to their own
        // faculty and keeps squad PII away from users without management rights.
        Gate::authorize('view', $eventParticipant);

        return Inertia::render('TeamRegistrationForms/Show', $service->build($eventParticipant));
    }
}
