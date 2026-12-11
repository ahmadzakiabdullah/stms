<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Reads and stores an organization's portal status: whether the public portal,
 * or the whole system, is closed for maintenance. Stored as plain settings rows,
 * so turning it on or off needs no deploy and no artisan command.
 */
class PortalStatusService
{
    public const MODE_NORMAL = 'normal';

    /** Public portal pages show the maintenance page; signed-in staff work as usual. */
    public const MODE_PUBLIC_CLOSED = 'public_closed';

    /** Public portal and every signed-in page are closed, except for settings managers. */
    public const MODE_SYSTEM_CLOSED = 'system_closed';

    public const MODES = [self::MODE_NORMAL, self::MODE_PUBLIC_CLOSED, self::MODE_SYSTEM_CLOSED];

    public const KEY_MODE = 'portal_status';

    public const KEY_MESSAGE_MS = 'portal_status_message_ms';

    public const KEY_MESSAGE_EN = 'portal_status_message_en';

    public const KEY_REOPEN_AT = 'portal_status_reopen_at';

    /** The reopening time is typed as Malaysian wall-clock time. */
    public const LOCAL_TIMEZONE = 'Asia/Kuala_Lumpur';

    private const KEYS = [self::KEY_MODE, self::KEY_MESSAGE_MS, self::KEY_MESSAGE_EN, self::KEY_REOPEN_AT];

    /** @var array<string, array{mode: string, message_ms: string, message_en: string, reopen_at: ?string}> */
    private array $memo = [];

    /**
     * The organization the public portal belongs to: the one named by
     * app.public_org_slug (as PublicPortalService picks it), else the active one.
     */
    public function publicOrganizationId(): ?string
    {
        $slug = config('app.public_org_slug');

        if ($slug) {
            $id = Organization::query()->active()->where('slug', $slug)->value('id');

            if ($id) {
                return $id;
            }
        }

        return Organization::query()->active()->value('id');
    }

    /**
     * @return array{mode: string, message_ms: string, message_en: string, reopen_at: ?string}
     */
    public function forOrganization(?string $organizationId): array
    {
        if (! $organizationId) {
            return $this->normalize([]);
        }

        return $this->memo[$organizationId] ??= $this->normalize(
            Setting::query()
                ->where('organization_id', $organizationId)
                ->whereIn('key', self::KEYS)
                ->pluck('value', 'key')
                ->all()
        );
    }

    /**
     * @param  array{mode: string, message_ms?: ?string, message_en?: ?string, reopen_at?: ?string}  $data
     */
    public function update(string $organizationId, array $data): void
    {
        $values = [
            self::KEY_MODE => $data['mode'],
            self::KEY_MESSAGE_MS => trim((string) ($data['message_ms'] ?? '')),
            self::KEY_MESSAGE_EN => trim((string) ($data['message_en'] ?? '')),
            self::KEY_REOPEN_AT => filled($data['reopen_at'] ?? null)
                ? CarbonImmutable::parse($data['reopen_at'], self::LOCAL_TIMEZONE)->toIso8601String()
                : '',
        ];

        DB::transaction(function () use ($organizationId, $values): void {
            foreach ($values as $key => $value) {
                // updateOrCreate keeps the activity log entry per changed key.
                Setting::updateOrCreate(
                    ['organization_id' => $organizationId, 'key' => $key],
                    ['value' => $value],
                );
            }
        });

        unset($this->memo[$organizationId]);
    }

    /**
     * The message for the visitor's language, falling back to the other language.
     *
     * @param  array{message_ms: string, message_en: string}  $status
     */
    public function messageFor(array $status, string $locale): string
    {
        return $locale === 'ms'
            ? ($status['message_ms'] ?: $status['message_en'])
            : ($status['message_en'] ?: $status['message_ms']);
    }

    /**
     * Seconds until the announced reopening time, for the Retry-After header.
     *
     * @param  array{reopen_at: ?string}  $status
     */
    public function retryAfterSeconds(array $status): int
    {
        if ($status['reopen_at']) {
            $seconds = CarbonImmutable::now()->diffInSeconds(CarbonImmutable::parse($status['reopen_at']), false);

            if ($seconds > 0) {
                return (int) ceil($seconds);
            }
        }

        return 600;
    }

    /**
     * @param  array<string, string|null>  $values
     * @return array{mode: string, message_ms: string, message_en: string, reopen_at: ?string}
     */
    private function normalize(array $values): array
    {
        $mode = $values[self::KEY_MODE] ?? self::MODE_NORMAL;

        return [
            'mode' => in_array($mode, self::MODES, true) ? $mode : self::MODE_NORMAL,
            'message_ms' => (string) ($values[self::KEY_MESSAGE_MS] ?? ''),
            'message_en' => (string) ($values[self::KEY_MESSAGE_EN] ?? ''),
            'reopen_at' => filled($values[self::KEY_REOPEN_AT] ?? null) ? $values[self::KEY_REOPEN_AT] : null,
        ];
    }
}
