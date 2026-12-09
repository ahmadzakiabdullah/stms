/** Label for a knockout side whose team is not known yet, e.g. "Group A winner" / "Johan Kumpulan A". */
export type SidePlaceholder = { name: string; name_ms?: string | null } | null | undefined;

export const placeholderLabel = (placeholder: SidePlaceholder, locale: string): string | null =>
    placeholder ? (locale === 'ms' ? placeholder.name_ms || placeholder.name : placeholder.name) : null;

/** "Semi-final 1", "3rd place" or "Final" for knockout fixtures; null for group fixtures. */
export const knockoutStageLabel = (
    stage: string | null | undefined,
    round: number | string | null | undefined,
    t: (key: string) => string,
): string | null => {
    switch (stage) {
        case 'quarter_final':
            return [t('Quarter-final'), round ? String(round) : null].filter(Boolean).join(' ');
        case 'semi_final':
            return [t('Semi-final'), round === 1 || round === 2 || round === '1' || round === '2' ? String(round) : null].filter(Boolean).join(' ');
        case 'bronze':
            return t('3rd place');
        case 'final':
            return t('Grand Final');
        case 'upper_r1':
            return t('Upper bracket round 1');
        case 'lower_r1':
            return t('Lower bracket round 1');
        case 'upper_final':
            return t('Upper bracket semi-final');
        case 'lower_final':
            return t('Lower bracket round 2 (3rd/4th)');
        case 'plate_semi_final':
            return [t('Plate semi-final'), round === 1 || round === 2 || round === '1' || round === '2' ? String(round) : null].filter(Boolean).join(' ');
        case 'plate_bronze':
            return t('Plate 3rd place');
        case 'plate_final':
            return t('Plate final');
        default:
            return null;
    }
};
