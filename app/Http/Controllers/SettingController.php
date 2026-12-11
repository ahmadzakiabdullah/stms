<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePortalStatusRequest;
use App\Http\Requests\UpdateSettingsRequest;
use App\Models\Setting;
use App\Services\PortalStatusService;
use App\Services\PublicPortalService;
use App\Services\SettingAssetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class SettingController extends Controller
{
    public function index(PortalStatusService $portalStatus)
    {
        Gate::authorize('view-settings');

        $settings = Setting::where('organization_id', Auth::user()->organization_id)
            ->pluck('value', 'key')
            ->toArray();

        return Inertia::render('Settings/Index', [
            'settings' => [
                'app_name' => $settings['app_name'] ?? config('app.name', 'STMS Portal'),
                'logo_url' => $settings['logo_url'] ?? null,
                'inverse_logo_url' => $settings['inverse_logo_url'] ?? null,
                'favicon_url' => $settings['favicon_url'] ?? null,
                'tournament_logo_url' => $settings['tournament_logo_url'] ?? null,
                'secretariat_address' => $settings['secretariat_address'] ?? '',
                'secretariat_email' => $settings['secretariat_email'] ?? '',
                'secretariat_phone' => $settings['secretariat_phone'] ?? '',
                'secretariat_facebook_url' => $settings['secretariat_facebook_url'] ?? '',
                'secretariat_instagram_url' => $settings['secretariat_instagram_url'] ?? '',
                'secretariat_tiktok_url' => $settings['secretariat_tiktok_url'] ?? '',
                'secretariat_youtube_url' => $settings['secretariat_youtube_url'] ?? '',
                'public_theme_dark' => $settings['public_theme_dark'] ?? '#10091F',
                'public_theme_primary' => $settings['public_theme_primary'] ?? '#3515B8',
                'public_theme_accent' => $settings['public_theme_accent'] ?? '#F21D32',
                'public_theme_highlight' => $settings['public_theme_highlight'] ?? '#FF8614',
                'public_theme_background' => $settings['public_theme_background'] ?? '#F7F6FC',
                'public_theme_text' => $settings['public_theme_text'] ?? '#17132F',
            ],
            'portalStatus' => $portalStatus->forOrganization($this->portalStatusOrganizationId($portalStatus)),
        ]);
    }

    public function updatePortalStatus(UpdatePortalStatusRequest $request, PortalStatusService $portalStatus): RedirectResponse
    {
        $organizationId = $this->portalStatusOrganizationId($portalStatus);

        if (! $organizationId) {
            return redirect()->back()->with('error', __('No organization to apply the portal status to.'));
        }

        $portalStatus->update($organizationId, $request->validated());

        return redirect()->back()->with('success', $request->validated('mode') === PortalStatusService::MODE_NORMAL
            ? __('Portal is open.')
            : __('Portal status updated.'));
    }

    /** A super-admin without an organization manages the public portal's organization. */
    private function portalStatusOrganizationId(PortalStatusService $portalStatus): ?string
    {
        return Auth::user()->organization_id ?? $portalStatus->publicOrganizationId();
    }

    public function update(UpdateSettingsRequest $request, SettingAssetService $assetService, PublicPortalService $publicPortal): RedirectResponse
    {
        Gate::authorize('update-settings');

        $orgId = Auth::user()->organization_id;

        if ($request->filled('app_name')) {
            Setting::updateOrCreate(
                ['organization_id' => $orgId, 'key' => 'app_name'],
                ['value' => $request->app_name]
            );
        }

        if ($request->hasFile('logo')) {
            $url = $assetService->store($request->file('logo'));
            Setting::updateOrCreate(
                ['organization_id' => $orgId, 'key' => 'logo_url'],
                ['value' => $url]
            );
        }

        foreach ([
            'secretariat_address',
            'secretariat_email',
            'secretariat_phone',
            'secretariat_facebook_url',
            'secretariat_instagram_url',
            'secretariat_tiktok_url',
            'secretariat_youtube_url',
        ] as $key) {
            Setting::updateOrCreate(
                ['organization_id' => $orgId, 'key' => $key],
                ['value' => (string) $request->input($key, '')]
            );
        }

        foreach (['public_theme_dark', 'public_theme_primary', 'public_theme_accent', 'public_theme_highlight', 'public_theme_background', 'public_theme_text'] as $key) {
            Setting::updateOrCreate(
                ['organization_id' => $orgId, 'key' => $key],
                ['value' => strtoupper($request->string($key)->toString())]
            );
        }

        if ($request->hasFile('inverse_logo')) {
            $url = $assetService->store($request->file('inverse_logo'));
            Setting::updateOrCreate(
                ['organization_id' => $orgId, 'key' => 'inverse_logo_url'],
                ['value' => $url]
            );
        }

        if ($request->hasFile('tournament_logo')) {
            $url = $assetService->store($request->file('tournament_logo'));
            Setting::updateOrCreate(
                ['organization_id' => $orgId, 'key' => 'tournament_logo_url'],
                ['value' => $url]
            );
        }

        if ($request->hasFile('favicon')) {
            $url = $assetService->store($request->file('favicon'));
            Setting::updateOrCreate(
                ['organization_id' => $orgId, 'key' => 'favicon_url'],
                ['value' => $url]
            );
        }

        $publicPortal->forgetForOrganization($orgId);

        return redirect()->back()->with('success', 'Settings updated.');
    }
}
