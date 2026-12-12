<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataTransferController;
use App\Http\Controllers\DeanVerificationController;
use App\Http\Controllers\DrawController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventParticipantController;
use App\Http\Controllers\EventPerformanceController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\FacultyDashboardController;
use App\Http\Controllers\HealthCheckController;
use App\Http\Controllers\MatchController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\ParticipantController;
use App\Http\Controllers\ParticipationConfirmationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicCertificateController;
use App\Http\Controllers\PublicPortalController;
use App\Http\Controllers\PublicStorageController;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\ReportingController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SessionDocumentController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SportCategoryController;
use App\Http\Controllers\SportController;
use App\Http\Controllers\SportDocumentController;
use App\Http\Controllers\TeamRegistrationFormController;
use App\Http\Controllers\TournamentController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HealthEndpointToken;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Routing\RedirectController;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/health', HealthCheckController::class)
    ->middleware(HealthEndpointToken::class);

// IIS cannot create Laravel's public/storage junction in this deployment.
// Serve only files from the configured public disk, while keeping legacy
// /storage URLs functional.
// Public files are cacheable (Cache-Control: public), so they must never carry
// session or XSRF cookies that a shared cache could hand to other visitors.
$statelessPublicFile = [
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
    ValidateCsrfToken::class,
    HandleInertiaRequests::class,
];
Route::get('/storage/{path}', PublicStorageController::class)
    ->where('path', '.*')
    ->withoutMiddleware($statelessPublicFile)
    ->name('public-storage.show');
Route::get('/public-files/{path}', PublicStorageController::class)
    ->where('path', '.*')
    ->withoutMiddleware($statelessPublicFile)
    ->name('public-files.show');

// Some IIS deployments send a non-GET method when resolving the application
// directory default document. Keep the clean root URL available while the
// controller remains read-only and only renders the public portal.
Route::any('/', PublicPortalController::class)->name('public.index');
Route::get('/schedule', [PublicPortalController::class, 'schedule'])->name('public.schedule');
Route::get('/athletes', [PublicPortalController::class, 'athletes'])->name('public.athletes');
Route::get('/athletes/{squadMember}', [PublicPortalController::class, 'athlete'])->name('public.athletes.show');
Route::get('/medals', [PublicPortalController::class, 'medals'])->name('public.medals');
Route::get('/sports', [PublicPortalController::class, 'sports'])->name('public.sports');
Route::get('/sports/{sport}/{event?}', [PublicPortalController::class, 'sport'])->where(['sport' => '[A-Za-z0-9-]+', 'event' => '[A-Za-z0-9-]+'])->name('public.sports.show');
Route::get('/faculties', [PublicPortalController::class, 'faculties'])->name('public.faculties');
Route::get('/venues', [PublicPortalController::class, 'venues'])->name('public.venues');
// Matches, results and live all share the same data as the consolidated schedule page.
// GET-only: Route::redirect() registers every verb, and under route:cache the first match wins,
// so it swallowed POST /results (results.store) in production. See CompiledRoutesTest.
foreach (['matches', 'results', 'live'] as $legacy) {
    Route::get('/'.$legacy, RedirectController::class)
        ->defaults('destination', '/schedule')
        ->defaults('status', 301)
        ->name('public.'.$legacy);
}
Route::get('/news', [PublicPortalController::class, 'info'])->defaults('section', 'news')->name('public.news');
Route::get('/downloads', [PublicPortalController::class, 'info'])->defaults('section', 'downloads')->name('public.downloads');
Route::get('/faq', [PublicPortalController::class, 'info'])->defaults('section', 'faq')->name('public.faq');
Route::get('/about', [PublicPortalController::class, 'info'])->defaults('section', 'about')->name('public.about');
Route::get('/general-information', [PublicPortalController::class, 'info'])->defaults('section', 'general')->name('public.general-information');
Route::get('/jawatankuasa-induk', [PublicPortalController::class, 'committee'])->name('public.committee');
Route::get('/jawatankuasa-pelaksana', [PublicPortalController::class, 'studentCommittee'])->name('public.student-committee');
Route::get('/pengerusi-permainan', [PublicPortalController::class, 'gameChairpersons'])->name('public.game-chairpersons');
Route::get('/tarikh-penting', [PublicPortalController::class, 'importantDates'])->name('public.important-dates');
Route::get('/contact-us', [PublicPortalController::class, 'contact'])->name('public.contact');
// Certificates: self-service lookup by matrix + IC number, signed download links, and verification by code.
Route::get('/sijil', [PublicCertificateController::class, 'index'])->name('public.certificates.index');
Route::post('/sijil', [PublicCertificateController::class, 'lookup'])->middleware('throttle:'.config('certificates.lookup_per_minute', 10).',1,certificate-lookup')->name('public.certificates.lookup');
Route::get('/sijil/muat-turun/{certificate}', [PublicCertificateController::class, 'download'])->middleware(['signed:relative', 'throttle:20,1,certificate-download'])->whereUuid('certificate')->name('public.certificates.download');
Route::get('/sijil/sahkan/{code?}', [PublicCertificateController::class, 'verify'])->middleware('throttle:60,1,certificate-verify')->where('code', '[A-Za-z0-9-]{1,40}')->name('public.certificates.verify');
Route::get('/sitemap.xml', [PublicPortalController::class, 'sitemap'])->name('public.sitemap');
Route::get('/robots.txt', [PublicPortalController::class, 'robots'])->name('public.robots');
Route::any('/index.php', static fn () => redirect('/', 301));
Route::post('/locale', function (Request $request) {
    $supportedLocales = config('app.supported_locales', []);
    if (! is_array($supportedLocales) || $supportedLocales === []) {
        $supportedLocales = ['en'];
    }

    $validated = $request->validate([
        'locale' => ['required', 'string', 'in:'.implode(',', $supportedLocales)],
    ]);

    $request->session()->put('locale', $validated['locale']);

    // Use 303 for POST locale changes so Inertia always follows with a GET.
    return redirect()->back(303)->withCookie(cookie('app_locale', $validated['locale'], 60 * 24 * 365, '/'));
})->name('locale.update');
// Legacy /portal mount path — redirect to the canonical root URL.
Route::redirect('/portal', '/', 301);
// Keep /portal/storage serving files directly for legacy URLs and IIS compatibility.
Route::get('/portal/storage/{path}', PublicStorageController::class)
    ->where('path', '.*')
    ->withoutMiddleware($statelessPublicFile)
    ->name('legacy-public-storage.show');

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(config('app.email_verification_required') ? ['auth', 'verified'] : ['auth'])
    ->name('dashboard');

// Profile remains available for unverified users so they can correct their email.
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

});

// All operational and administrative functions require a verified email.
Route::middleware(config('app.email_verification_required') ? ['auth', 'verified'] : ['auth'])->group(function () {
    // Faculty Dashboard is merged into the main dashboard (see DashboardController)
    Route::redirect('/faculty', '/dashboard');

    // Faculty squad management (faculty-representative role)
    Route::middleware('role:faculty-representative')->group(function () {
        Route::get('/faculty/registrations', [FacultyDashboardController::class, 'registrations'])->name('faculty.registrations');
        Route::post('/faculty/squad', [FacultyDashboardController::class, 'storeSquad'])->name('faculty.squad.store');
        Route::post('/faculty/squad/import', [FacultyDashboardController::class, 'importSquad'])->name('faculty.squad.import');
        Route::get('/faculty/squad/template', [FacultyDashboardController::class, 'downloadTemplate'])->name('faculty.squad.template');
        Route::delete('/faculty/squad/{squadMember}', [FacultyDashboardController::class, 'destroySquad'])->name('faculty.squad.destroy');
    });

    // NOTE: plain throttle:N,M keys the counter by user only, so every group
    // MUST pass its own prefix (3rd arg) or all groups share one counter.
    // Dean Verification Dashboard (rate limited for approvals)
    Route::get('/dean', [DeanVerificationController::class, 'index'])->name('dean.dashboard');
    Route::middleware('throttle:30,1,dean')->group(function () {
        Route::post('/dean/approve/{eventParticipant}', [DeanVerificationController::class, 'approve'])->name('dean.approve');
        Route::post('/dean/approve-bulk', [DeanVerificationController::class, 'approveBulk'])->name('dean.approve-bulk');
        Route::post('/dean/reject/{eventParticipant}', [DeanVerificationController::class, 'reject'])->name('dean.reject');
    });

    // M1: Organization foundation (see CURRENT_STATE.md + docs)
    Route::get('/organizations', [OrganizationController::class, 'index'])->name('organizations.index');
    Route::post('/organizations', [OrganizationController::class, 'store'])->name('organizations.store');
    Route::put('/organizations/{organization}', [OrganizationController::class, 'update'])->name('organizations.update');
    Route::delete('/organizations/{organization}', [OrganizationController::class, 'destroy'])->name('organizations.destroy');

    // M1: User Management + RBAC
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::put('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

    // Roles & Permissions
    Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
    Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

    // M2: Sport (core, complete CRUD)
    Route::get('/manage/sports', [SportController::class, 'index'])->name('sports.index');
    Route::post('/manage/sports', [SportController::class, 'store'])->name('sports.store');
    Route::put('/manage/sports/{sport}', [SportController::class, 'update'])->name('sports.update');
    Route::delete('/manage/sports/{sport}', [SportController::class, 'destroy'])->name('sports.destroy');
    Route::post('/manage/sports/{sport}/documents', [SportDocumentController::class, 'store'])->name('sports.documents.store');
    Route::get('/manage/sports/{sport}/documents/available', [SportDocumentController::class, 'available'])->name('sports.documents.available');
    Route::post('/manage/sports/{sport}/documents/select', [SportDocumentController::class, 'select'])->name('sports.documents.select');
    Route::delete('/manage/sport-documents/{sportDocument}', [SportDocumentController::class, 'destroy'])->name('sports.documents.destroy');

    // M2: SportCategory (basic per-sport management)
    Route::get('/sport-categories', [SportCategoryController::class, 'index'])->name('sport-categories.index');
    Route::post('/sport-categories', [SportCategoryController::class, 'store'])->name('sport-categories.store');
    Route::put('/sport-categories/{sportCategory}', [SportCategoryController::class, 'update'])->name('sport-categories.update');
    Route::delete('/sport-categories/{sportCategory}', [SportCategoryController::class, 'destroy'])->name('sport-categories.destroy');

    // M2: Session Management
    Route::get('/sessions', [SessionController::class, 'index'])->name('sessions.index');
    Route::post('/sessions', [SessionController::class, 'store'])->name('sessions.store');
    Route::put('/sessions/{session}', [SessionController::class, 'update'])->name('sessions.update');
    Route::delete('/sessions/{session}', [SessionController::class, 'destroy'])->name('sessions.destroy');
    Route::post('/sessions/{session}/documents', [SessionDocumentController::class, 'store'])->name('sessions.documents.store');
    Route::get('/sessions/{session}/documents/available', [SessionDocumentController::class, 'available'])->name('sessions.documents.available');
    Route::post('/sessions/{session}/documents/select', [SessionDocumentController::class, 'select'])->name('sessions.documents.select');
    Route::delete('/manage/session-documents/{sportDocument}', [SessionDocumentController::class, 'destroy'])->name('sessions.documents.destroy');

    // M2: Tournament (Basic)
    Route::get('/tournaments', [TournamentController::class, 'index'])->name('tournaments.index');
    Route::post('/tournaments', [TournamentController::class, 'store'])->name('tournaments.store');
    Route::put('/tournaments/{tournament}', [TournamentController::class, 'update'])->name('tournaments.update');
    Route::delete('/tournaments/{tournament}', [TournamentController::class, 'destroy'])->name('tournaments.destroy');
    Route::post('/tournaments/{tournament}/generate-events', [TournamentController::class, 'generateEvents'])->name('tournaments.generate-events');

    // M2: Event (completion of core hierarchy)
    Route::get('/events', [EventController::class, 'index'])->name('events.index');
    Route::post('/events', [EventController::class, 'store'])->name('events.store');
    Route::put('/events/{event}', [EventController::class, 'update'])->name('events.update');
    Route::delete('/events/{event}', [EventController::class, 'destroy'])->name('events.destroy');
    Route::get('/events/{event}/draw-result', [DrawController::class, 'show'])->name('events.draw-result');
    Route::middleware('throttle:10,1,draw')->group(function () {
        Route::post('/events/{event}/draw', [DrawController::class, 'draw'])->name('events.draw');
        Route::post('/events/{event}/draw/generate-fixtures', [DrawController::class, 'generateFixtures'])->name('events.generate-fixtures');
        Route::post('/events/{event}/draw/reset', [DrawController::class, 'resetDraw'])->name('events.reset-draw');
        Route::post('/events/{event}/draw/versions/{drawVersion}/rollback', [DrawController::class, 'rollback'])->name('events.draw.rollback');
        Route::post('/events/batch-delete', [EventController::class, 'batchDestroy'])->name('events.batch-destroy');
    });
    // Group edits (reorder clicks, and "Save" sending one move per participant)
    // get their own looser bucket so they cannot use up the draw/fixture limit.
    Route::middleware('throttle:60,1,draw-edit')->group(function () {
        Route::post('/events/{event}/draw/reorder-pool', [DrawController::class, 'reorderPool'])->name('events.draw.reorder-pool');
        Route::post('/events/{event}/draw/reorder-fixtures', [DrawController::class, 'reorderFixtures'])->name('events.draw.reorder-fixtures');
        Route::post('/events/{event}/draw/move-participant', [DrawController::class, 'moveParticipant'])->name('events.draw.move-participant');
    });

    // Timed events (e.g. cycling): results are recorded times, not matches.
    Route::get('/timed-results', [EventPerformanceController::class, 'index'])->name('performances.index');
    Route::get('/events/{event}/performances', [EventPerformanceController::class, 'show'])->name('events.performances');
    Route::middleware('throttle:30,1,results')->group(function () {
        Route::put('/events/{event}/performances', [EventPerformanceController::class, 'update'])->name('events.performances.update');
        Route::put('/events/{event}/performances/races', [EventPerformanceController::class, 'updateRaces'])->name('events.performances.races');
        Route::put('/events/{event}/performances/tie-order', [EventPerformanceController::class, 'updateTieOrder'])->name('events.performances.tie-order');
        Route::post('/events/{event}/performances/approve', [EventPerformanceController::class, 'approve'])->name('events.performances.approve');
        Route::post('/events/{event}/performances/unapprove', [EventPerformanceController::class, 'unapprove'])->name('events.performances.unapprove');
    });

    // M3: Participant & Registration
    Route::get('/participants', [ParticipantController::class, 'index'])->name('participants.index');
    Route::get('/participants/import/template', [ParticipantController::class, 'downloadImportTemplate'])->name('participants.import.template');
    Route::post('/participants', [ParticipantController::class, 'store'])->name('participants.store');
    Route::put('/participants/{participant}', [ParticipantController::class, 'update'])->name('participants.update');
    Route::delete('/participants/{participant}', [ParticipantController::class, 'destroy'])->name('participants.destroy');
    Route::middleware('throttle:10,1,participant-import')->group(function () {
        Route::post('/participants/import/preview', [ParticipantController::class, 'previewImport'])->name('participants.import.preview');
        Route::post('/participants/import/confirm', [ParticipantController::class, 'confirmImport'])->name('participants.import.confirm');
        Route::post('/participants/import/queue', [ParticipantController::class, 'queueImport'])->name('participants.import.queue');
    });

    Route::get('/registrations', [RegistrationController::class, 'index'])->name('registrations.index');
    Route::post('/registrations', [RegistrationController::class, 'store'])->name('registrations.store');
    Route::put('/registrations/{registration}', [RegistrationController::class, 'update'])->name('registrations.update');
    Route::delete('/registrations/{registration}', [RegistrationController::class, 'destroy'])->name('registrations.destroy');

    Route::get('/event-participants', [EventParticipantController::class, 'index'])->name('event-participants.index');
    Route::get('/faculty/register-events', [EventParticipantController::class, 'registerEvents'])->name('faculty.register-events');
    Route::get('/participation-confirmations', [ParticipationConfirmationController::class, 'index'])->name('participation-confirmations.index');
    Route::get('/event-participants/{eventParticipant}/team-form', [TeamRegistrationFormController::class, 'show'])->name('event-participants.team-form');
    Route::get('/event-participants/import/template', [EventParticipantController::class, 'downloadImportTemplate'])->name('event-participants.import.template');
    Route::middleware('throttle:30,1,event-participants')->group(function () {
        Route::post('/event-participants', [EventParticipantController::class, 'store'])->name('event-participants.store');
        Route::post('/event-participants/import', [EventParticipantController::class, 'import'])->name('event-participants.import');
        Route::post('/event-participants/import/queue', [EventParticipantController::class, 'queueImport'])->name('event-participants.import.queue');
        Route::post('/event-participants/batch-status', [EventParticipantController::class, 'batchUpdateStatus'])->name('event-participants.batch-status');
        Route::post('/dashboard/registrations', [EventParticipantController::class, 'storeBatch'])->name('event-participants.store-batch');
        Route::patch('/event-participants/{eventParticipant}/status', [EventParticipantController::class, 'updateStatus'])->name('event-participants.status');
        // IIS deployments may reject PATCH before Laravel receives the request.
        // Keep a POST equivalent for method-constrained subfolder hosting.
        Route::post('/event-participants/{eventParticipant}/status', [EventParticipantController::class, 'updateStatus'])->name('event-participants.status-post');
        Route::post('/event-participants/{eventParticipant}/withdraw', [EventParticipantController::class, 'withdraw'])->name('event-participants.withdraw');
        Route::delete('/event-participants/{eventParticipant}', [EventParticipantController::class, 'destroy'])->name('event-participants.destroy');
        Route::post('/event-participants/{eventParticipant}/squad', [EventParticipantController::class, 'storeSquad'])->name('event-participants.squad.store');
        Route::put('/event-participants/{eventParticipant}/squad/{squadMember}', [EventParticipantController::class, 'updateSquad'])->name('event-participants.squad.update');
        Route::delete('/event-participants/{eventParticipant}/squad/{squadMember}', [EventParticipantController::class, 'destroySquad'])->name('event-participants.squad.destroy');
    });

    // M4: Match Scheduling (rate limited for mutations)
    Route::get('/manage/matches', [MatchController::class, 'index'])->name('matches.index');
    Route::middleware('throttle:30,1,matches')->group(function () {
        Route::post('/manage/matches', [MatchController::class, 'store'])->name('matches.store');
        Route::put('/manage/matches/{match}', [MatchController::class, 'update'])->name('matches.update');
        Route::delete('/manage/matches/{match}', [MatchController::class, 'destroy'])->name('matches.destroy');
        Route::post('/manage/matches/{event}/generate-knockout', [MatchController::class, 'generateKnockout'])->name('matches.generate-knockout');
    });

    // M4: Result Entry (rate limited for mutations)
    Route::get('/results/manage', [ResultController::class, 'index'])->name('results.index');
    Route::get('/results/record', [ResultController::class, 'record'])->name('results.record');
    Route::middleware('throttle:30,1,results')->group(function () {
        Route::post('/results', [ResultController::class, 'store'])->name('results.store');
        Route::put('/results/{result}', [ResultController::class, 'update'])->name('results.update');
        Route::delete('/results/{result}', [ResultController::class, 'destroy'])->name('results.destroy');
        Route::post('/results/{result}/submit', [ResultController::class, 'submit'])->name('results.submit');
        Route::post('/results/{result}/approve', [ResultController::class, 'approve'])->name('results.approve');
        Route::post('/results/approve-batch', [ResultController::class, 'approveBatch'])->name('results.approve-batch');
        Route::post('/results/record/{match}/live', [ResultController::class, 'setLive'])->name('results.live');
        Route::post('/results/{result}/lock', [ResultController::class, 'lock'])->name('results.lock');
        Route::post('/results/{result}/unlock', [ResultController::class, 'unlock'])->name('results.unlock');
    });

    // M5: Rankings (rate limited for strategy updates)
    Route::get('/rankings', [RankingController::class, 'index'])->name('rankings.index');
    Route::middleware('throttle:10,1,rankings')->group(function () {
        Route::put('/rankings/{tournament}/strategy', [RankingController::class, 'updateStrategy'])->name('rankings.updateStrategy');
        Route::put('/rankings/session/{session}/strategy', [RankingController::class, 'updateSessionStrategy'])->name('rankings.updateSessionStrategy');
    });

    // M6: Exports (rate limited — resource intensive)
    Route::middleware('throttle:10,1,exports')->group(function () {
        Route::post('/exports/queue', [ExportController::class, 'queueExcel'])->name('exports.queue');
        Route::get('/exports/fixtures/pdf', [ExportController::class, 'fixturesPdf'])->name('exports.fixtures.pdf');
        Route::get('/exports/fixtures/excel', [ExportController::class, 'fixturesExcel'])->name('exports.fixtures.excel');
        Route::get('/exports/results/pdf', [ExportController::class, 'resultsPdf'])->name('exports.results.pdf');
        Route::get('/exports/results/excel', [ExportController::class, 'resultsExcel'])->name('exports.results.excel');
        Route::get('/exports/rankings/{tournament}/pdf', [ExportController::class, 'rankingsPdf'])->name('exports.rankings.pdf');
        Route::get('/exports/rankings/{tournament}/excel', [ExportController::class, 'rankingsExcel'])->name('exports.rankings.excel');
        Route::get('/exports/medals/{session}/pdf', [ExportController::class, 'medalTallyPdf'])->name('exports.medals.pdf');
        Route::get('/exports/medals/{session}/excel', [ExportController::class, 'medalTallyExcel'])->name('exports.medals.excel');
        Route::get('/exports/match-sheet/{fixture}', [ExportController::class, 'matchSheet'])->name('exports.matchSheet');
        Route::get('/exports/result-sheet/{fixture}', [ExportController::class, 'resultSheet'])->name('exports.resultSheet');
    });

    Route::get('/data-transfers/{id}', [DataTransferController::class, 'show'])->name('data-transfers.show');
    Route::get('/data-transfers/{id}/download', [DataTransferController::class, 'download'])->name('data-transfers.download');

    // M6: Reporting Dashboard
    Route::get('/reports', [ReportingController::class, 'index'])->name('reports.index');

    // Certificates (issued per event once its results are official)
    Route::get('/certificates', [CertificateController::class, 'index'])->name('certificates.index');
    Route::get('/certificates/events/{event:id}', [CertificateController::class, 'show'])->name('certificates.events.show');
    Route::middleware('throttle:20,1,certificates')->group(function () {
        Route::post('/certificates/template', [CertificateController::class, 'updateTemplate'])->name('certificates.template.update');
        Route::post('/certificates/events/{event:id}/issue', [CertificateController::class, 'issue'])->name('certificates.events.issue');
        Route::post('/certificates/events/{event:id}/revoke', [CertificateController::class, 'revokeEvent'])->name('certificates.events.revoke');
        Route::post('/certificates/{certificate}/revoke', [CertificateController::class, 'revoke'])->name('certificates.revoke');
        Route::get('/certificates/events/{event:id}/pdf', [CertificateController::class, 'downloadEvent'])->name('certificates.events.pdf');
        Route::get('/certificates/{certificate}/pdf', [CertificateController::class, 'download'])->name('certificates.pdf');
        Route::get('/certificates/sessions/{session:id}/faculties/{participant:id}/pdf', [CertificateController::class, 'downloadFaculty'])->withoutScopedBindings()->name('certificates.faculties.pdf');
    });

    // Settings
    Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
    Route::post('/settings', [SettingController::class, 'update'])->name('settings.update');
    Route::put('/settings/portal-status', [SettingController::class, 'updatePortalStatus'])->name('settings.portal-status.update');

    // Activity Log
    Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');

});

Route::middleware(config('app.email_verification_required') ? ['auth', 'verified'] : ['auth'])->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.mark-read');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllAsRead'])->name('notifications.mark-all-read');
});

require __DIR__.'/auth.php';
