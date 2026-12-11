import { router } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/ConfirmDialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { useI18n } from '@/lib/i18n';

export type PortalStatusMode = 'normal' | 'public_closed' | 'system_closed';

export interface PortalStatus {
    mode: PortalStatusMode;
    message_ms: string;
    message_en: string;
    reopen_at: string | null;
}

const MODES: Array<{ value: PortalStatusMode; label: string; description: string }> = [
    { value: 'normal', label: 'Normal', description: 'Public portal and system are open to everyone.' },
    { value: 'public_closed', label: 'Close public portal', description: 'Visitors see the maintenance page. Signed-in staff keep working as usual.' },
    { value: 'system_closed', label: 'Close whole system', description: 'Public portal and every signed-in page are closed. Only users who manage settings can still sign in.' },
];

/** ISO time from the server to the `YYYY-MM-DDTHH:mm` a datetime-local input takes, in Malaysian time. */
function toLocalInput(iso: string | null): string {
    if (!iso) return '';
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('en-GB', {
            timeZone: 'Asia/Kuala_Lumpur',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        })
            .formatToParts(new Date(iso))
            .map((part) => [part.type, part.value]),
    );
    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
}

export function PortalStatusCard({ status }: { status: PortalStatus }) {
    const { t } = useI18n();
    const [mode, setMode] = useState<PortalStatusMode>(status.mode);
    const [messageMs, setMessageMs] = useState(status.message_ms);
    const [messageEn, setMessageEn] = useState(status.message_en);
    const [reopenAt, setReopenAt] = useState(toLocalInput(status.reopen_at));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const [confirmOpen, setConfirmOpen] = useState(false);

    const submit = () => {
        setSaving(true);
        router.put(
            route('settings.portal-status.update'),
            { mode, message_ms: messageMs, message_en: messageEn, reopen_at: reopenAt || null },
            {
                preserveScroll: true,
                onError: (next) => setErrors(next),
                onSuccess: () => setErrors({}),
                onFinish: () => {
                    setSaving(false);
                    setConfirmOpen(false);
                },
            },
        );
    };

    const handleSave = () => {
        // Closing the whole system signs every other user out of their work: ask first.
        if (mode === 'system_closed' && status.mode !== 'system_closed') {
            setConfirmOpen(true);
            return;
        }
        submit();
    };

    return (
        <Card className={status.mode !== 'normal' ? 'border-destructive/50' : undefined}>
            <CardHeader>
                <div className="flex flex-wrap items-center gap-2">
                    <CardTitle>{t('Portal Status')}</CardTitle>
                    {status.mode !== 'normal' && <Badge variant="destructive">{t('Maintenance on')}</Badge>}
                </div>
                <CardDescription>{t('Close the public portal or the whole system for maintenance. Takes effect as soon as you save.')}</CardDescription>
            </CardHeader>
            <CardContent className="space-y-5">
                <RadioGroup value={mode} onValueChange={(value: string) => setMode(value as PortalStatusMode)} aria-label={t('Portal Status')}>
                    {MODES.map((option) => (
                        <Label
                            key={option.value}
                            htmlFor={`portal-status-${option.value}`}
                            className="flex cursor-pointer items-start gap-3 rounded-lg border p-3 font-normal has-[[data-state=checked]]:border-primary has-[[data-state=checked]]:bg-primary/5"
                        >
                            <RadioGroupItem id={`portal-status-${option.value}`} value={option.value} className="mt-0.5" />
                            <span className="space-y-1">
                                <span className="block text-sm font-semibold">{t(option.label)}</span>
                                <span className="block text-sm text-muted-foreground">{t(option.description)}</span>
                            </span>
                        </Label>
                    ))}
                </RadioGroup>
                {errors.mode && <p className="text-sm text-destructive">{errors.mode}</p>}

                {mode !== 'normal' && (
                    <div className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="portal-status-message-ms">{t('Message (Bahasa Melayu)')}</Label>
                                <textarea id="portal-status-message-ms" rows={3} maxLength={500} className="w-full rounded-md border bg-background px-3 py-2 text-sm" value={messageMs} onChange={(event) => setMessageMs(event.target.value)} placeholder={t('e.g. Results are being updated. Please come back at 3 pm.')} />
                                {errors.message_ms && <p className="text-sm text-destructive">{errors.message_ms}</p>}
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="portal-status-message-en">{t('Message (English)')}</Label>
                                <textarea id="portal-status-message-en" rows={3} maxLength={500} className="w-full rounded-md border bg-background px-3 py-2 text-sm" value={messageEn} onChange={(event) => setMessageEn(event.target.value)} />
                                {errors.message_en && <p className="text-sm text-destructive">{errors.message_en}</p>}
                            </div>
                        </div>
                        <div className="space-y-2 sm:max-w-xs">
                            <Label htmlFor="portal-status-reopen-at">{t('Expected to reopen (optional)')}</Label>
                            <Input id="portal-status-reopen-at" type="datetime-local" value={reopenAt} onChange={(event) => setReopenAt(event.target.value)} />
                            <p className="text-xs text-muted-foreground">{t('Shown to visitors only. The portal does not reopen by itself.')}</p>
                            {errors.reopen_at && <p className="text-sm text-destructive">{errors.reopen_at}</p>}
                        </div>
                    </div>
                )}

                <div className="flex justify-end">
                    <Button
                        type="button"
                        onClick={handleSave}
                        disabled={saving}
                        className={mode === 'normal' ? undefined : 'bg-destructive text-white hover:bg-destructive/90'}
                    >
                        {saving ? t('Saving...') : t('Save Portal Status')}
                    </Button>
                </div>
            </CardContent>

            <ConfirmDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                title={t('Close the whole system?')}
                description={t('Everyone except users who manage settings will see the maintenance page, including sport managers entering results.')}
                confirmLabel={t('Close whole system')}
                destructive
                processing={saving}
                onConfirm={submit}
            />
        </Card>
    );
}
