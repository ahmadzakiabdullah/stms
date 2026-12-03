import { useI18n } from '@/lib/i18n';

export type NamedParticipant = { name?: string | null; name_ms?: string | null; short_name?: string | null };

export const participantFullName = (participant: NamedParticipant, locale: string): string =>
    (locale === 'ms' ? participant.name_ms || participant.name : participant.name) || '';

/**
 * A participant's short code (e.g. "FTKIP") where it has one, else its name.
 * The full name stays available as a tooltip and to screen readers.
 */
export default function ParticipantName({ participant, className }: { participant: NamedParticipant; className?: string }) {
    const { locale } = useI18n();
    const full = participantFullName(participant, locale);
    const short = participant.short_name;

    if (!short || short === full) return <span className={className}>{full}</span>;

    return (
        <span className={className} title={full}>
            <span aria-hidden="true">{short}</span>
            <span className="sr-only">{full}</span>
        </span>
    );
}
