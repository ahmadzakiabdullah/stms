const lowercaseParticles = new Set(['bin', 'binti', 'a/l', 'a/p']);

/** Normalize name casing for display only; callers should keep the stored value unchanged. */
export function formatPersonName(value: string | null | undefined, locale = 'ms'): string {
    if (!value) return '';

    const localeTag = locale === 'ms' ? 'ms-MY' : 'en-MY';
    const words = value.trim().toLocaleLowerCase(localeTag).split(/(\s+)/);
    let wordIndex = 0;

    return words.map((word) => {
        if (!word.trim()) return word;
        const index = wordIndex++;
        if (index > 0 && lowercaseParticles.has(word)) return word;

        return word.split(/([-'])/).map((part) => {
            if (part === '-' || part === "'") return part;
            if (/^[a-z]\.$/i.test(part)) return part.toLocaleUpperCase(localeTag);
            return part ? part.charAt(0).toLocaleUpperCase(localeTag) + part.slice(1) : part;
        }).join('');
    }).join('');
}
