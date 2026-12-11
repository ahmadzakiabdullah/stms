<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\PortalStatusService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the maintenance page when an organization has closed its public portal
 * or its whole system from Settings. Users who can change settings always pass,
 * so whoever closed the portal can open it again; sign-in, sign-out, settings
 * and file routes are never closed.
 */
class EnforcePortalStatus
{
    /** Route names that stay open in every mode (patterns as Str::is takes them). */
    private const ALWAYS_OPEN = [
        'login',
        'logout',
        'password.*',
        'verification.*',
        'locale.update',
        'settings.*',
        'public.robots',
        'public-storage.show',
        'public-files.show',
        'legacy-public-storage.show',
        'sanctum.csrf-cookie',
    ];

    public function __construct(private readonly PortalStatusService $portalStatus) {}

    public function handle(Request $request, Closure $next): Response
    {
        $name = $request->route()?->getName();

        if (! $name || Str::is(self::ALWAYS_OPEN, $name)) {
            return $next($request);
        }

        /** @var User|null $user */
        $user = $request->user();

        if (str_starts_with($name, 'public.')) {
            $status = $this->portalStatus->forOrganization($this->portalStatus->publicOrganizationId());

            if ($status['mode'] !== PortalStatusService::MODE_NORMAL && ! $this->canBypass($user)) {
                return $this->maintenanceResponse($request, $status, $user);
            }

            return $next($request);
        }

        // Guests on signed-in pages are sent to the login page by the auth middleware.
        if ($user) {
            $status = $this->portalStatus->forOrganization(
                $user->organization_id ?? $this->portalStatus->publicOrganizationId()
            );

            if ($status['mode'] === PortalStatusService::MODE_SYSTEM_CLOSED && ! $this->canBypass($user)) {
                return $this->maintenanceResponse($request, $status, $user);
            }
        }

        return $next($request);
    }

    private function canBypass(?User $user): bool
    {
        return $user?->can('update-settings') ?? false;
    }

    /**
     * @param  array{mode: string, message_ms: string, message_en: string, reopen_at: ?string}  $status
     */
    private function maintenanceResponse(Request $request, array $status, ?User $user): Response
    {
        $retryAfter = $this->portalStatus->retryAfterSeconds($status);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()
                ->json(['message' => 'The portal is closed for maintenance.'], Response::HTTP_SERVICE_UNAVAILABLE)
                ->header('Retry-After', (string) $retryAfter);
        }

        return Inertia::render('Public/Maintenance', [
            'scope' => $status['mode'],
            'message' => $this->portalStatus->messageFor($status, app()->getLocale()),
            'reopenAt' => $status['reopen_at'],
            'signedIn' => $user !== null,
        ])
            ->toResponse($request)
            ->setStatusCode(Response::HTTP_SERVICE_UNAVAILABLE)
            ->withHeaders(['Retry-After' => (string) $retryAfter]);
    }
}
