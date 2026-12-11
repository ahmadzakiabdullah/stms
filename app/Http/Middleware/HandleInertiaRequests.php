<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Models\Setting;
use App\Services\PortalStatusService;
use App\Services\PublicPortalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /** Settings safe to send to anonymous visitors (plus public_theme_* and secretariat_*). */
    private const PUBLIC_SETTING_KEYS = [
        'app_name',
        'logo_url',
        'inverse_logo_url',
        'tournament_logo_url',
        'favicon_url',
    ];

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return config('app.asset_version', parent::version($request));
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $supportedLocales = config('app.supported_locales', []);
        if (! is_array($supportedLocales) || $supportedLocales === []) {
            $supportedLocales = ['en', 'ms'];
        }

        $shared = [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? (function () use ($user) {
                    try {
                        return $user->loadMissing('roles');
                    } catch (\Throwable $e) {
                        $this->logShareFallback($request, 'auth_user_roles', $e);

                        return $user;
                    }
                })() : null,
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
            ],
            'locale' => app()->getLocale(),
            'locales' => collect(config('app.locale_labels', []))
                ->only($supportedLocales)
                ->map(fn (string $label, string $code): array => [
                    'code' => $code,
                    'label' => $label,
                ])
                ->values(),
            'settings' => function () use ($request) {
                $orgId = $request->user()?->organization_id
                    ?? Organization::where('is_active', true)->value('id');

                if (! $orgId) {
                    return [];
                }

                $settings = Setting::where('organization_id', $orgId)->pluck('value', 'key');

                // Anonymous visitors only receive settings the public site renders,
                // so a sensitive value saved as a setting later is never broadcast.
                if (! $request->user()) {
                    $settings = $settings->filter(
                        fn ($value, string $key): bool => in_array($key, self::PUBLIC_SETTING_KEYS, true)
                            || str_starts_with($key, 'public_theme_')
                            || str_starts_with($key, 'secretariat_'),
                    );
                }

                return $settings->toArray();
            },
            'app' => function () use ($request) {
                $orgId = $request->user()?->organization_id
                    ?? Organization::where('is_active', true)->value('id');
                $appName = $orgId
                    ? Setting::where('organization_id', $orgId)->where('key', 'app_name')->value('value')
                    : null;

                return [
                    'name' => $appName ?? config('app.name', 'STMS Portal'),
                ];
            },
            'session_branding' => function () {
                try {
                    return app(PublicPortalService::class)->publicContext()['session_branding']
                        ?? ['logo_url' => null, 'inverse_logo_url' => null];
                } catch (\Throwable $e) {
                    return ['logo_url' => null, 'inverse_logo_url' => null];
                }
            },
        ];

        if ($user) {
            $isSuperAdmin = false;
            try {
                $isSuperAdmin = $user->hasRole('super-admin');
            } catch (\Throwable $e) {
                $isSuperAdmin = false;
                $this->logShareFallback($request, 'super_admin_role', $e);
            }

            try {
                $shared['currentOrganization'] = $user->organization;
            } catch (\Throwable $e) {
                $shared['currentOrganization'] = null;
                $this->logShareFallback($request, 'current_organization', $e);
            }

            $shared['isSuperAdmin'] = $isSuperAdmin;

            try {
                $shared['isFacultyRep'] = $user->hasRole('faculty-representative') && $user->participant_id;
            } catch (\Throwable $e) {
                $shared['isFacultyRep'] = false;
                $this->logShareFallback($request, 'faculty_representative_role', $e);
            }

            try {
                $shared['isDean'] = $user->hasRole('dean') && $user->participant_id;
            } catch (\Throwable $e) {
                $shared['isDean'] = false;
                $this->logShareFallback($request, 'dean_role', $e);
            }

            // Signed-in pages show a banner while the portal is closed for maintenance.
            $shared['portalStatus'] = function () use ($request, $user): array {
                try {
                    $portalStatus = app(PortalStatusService::class);
                    $status = $portalStatus->forOrganization(
                        $user->organization_id ?? $portalStatus->publicOrganizationId()
                    );

                    return ['mode' => $status['mode'], 'reopen_at' => $status['reopen_at']];
                } catch (\Throwable $e) {
                    $this->logShareFallback($request, 'portal_status', $e);

                    return ['mode' => PortalStatusService::MODE_NORMAL, 'reopen_at' => null];
                }
            };

            // For super admins, provide all active organizations for switching/context
            if ($isSuperAdmin) {
                try {
                    $shared['organizations'] = Organization::query()
                        ->active()
                        ->orderBy('name')
                        ->get(['id', 'name', 'slug']);
                } catch (\Throwable $e) {
                    $shared['organizations'] = [];
                    $this->logShareFallback($request, 'organizations', $e);
                }
            }

            try {
                $shared['notification_count'] = $user->unreadNotifications()->count();
                $shared['notifications'] = $user->notifications()->take(5)->get()->map(function ($n) {
                    return [
                        'id' => $n->id,
                        'data' => $n->data,
                        'read_at' => $n->read_at,
                        'created_at' => $n->created_at->diffForHumans(),
                    ];
                });
            } catch (\Throwable $e) {
                $shared['notification_count'] = 0;
                $shared['notifications'] = [];
                $this->logShareFallback($request, 'notifications', $e);
            }
        }

        return $shared;
    }

    private function logShareFallback(Request $request, string $operation, \Throwable $exception): void
    {
        Log::warning('Inertia shared prop fallback activated.', [
            'operation' => $operation,
            'exception' => $exception,
            'correlation_id' => $request->attributes->get('correlation_id'),
            'user_id' => $request->user()?->uuid,
            'organization_id' => $request->user()?->organization_id,
            'route' => $request->path(),
        ]);
    }
}
