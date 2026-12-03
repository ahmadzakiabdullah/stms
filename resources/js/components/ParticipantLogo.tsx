import { cn } from '@/lib/utils';
import SafeImage from '@/components/SafeImage';
import { useEffect, useState } from 'react';

export interface ParticipantLogoSource {
    name?: string | null;
    logo_url?: string | null;
    inverse_logo_url?: string | null;
}

export type ParticipantLogoSize = 'xs' | 'sm' | 'md' | 'lg' | 'xl' | '2xl';

interface ParticipantLogoProps {
    participant?: ParticipantLogoSource | null;
    surface?: 'light' | 'dark';
    size?: ParticipantLogoSize;
    /** "wide" gives a 2:1 box, so wordmark logos (most faculty logos) are not shrunk to fit a square. */
    shape?: 'square' | 'wide';
    className?: string;
    alt?: string;
}

const sizeClasses: Record<ParticipantLogoSize, string> = {
    xs: 'size-6',
    sm: 'size-9',
    md: 'size-10',
    lg: 'size-12',
    xl: 'size-14',
    '2xl': 'size-[150px]',
};

const wideSizeClasses: Record<ParticipantLogoSize, string> = {
    xs: 'h-6 w-12',
    sm: 'h-9 w-[4.5rem]',
    md: 'h-10 w-20',
    lg: 'h-12 w-24',
    xl: 'h-14 w-28',
    '2xl': 'h-[150px] w-[300px]',
};

const initials = (name?: string | null) => (name || '?')
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() || '')
    .join('') || '?';

export default function ParticipantLogo({
    participant,
    surface = 'light',
    size = 'md',
    shape = 'square',
    className,
    alt,
}: ParticipantLogoProps) {
    const standardUrl = participant?.logo_url ?? null;
    const inverseUrl = participant?.inverse_logo_url ?? null;
    const imageUrl = surface === 'dark' ? inverseUrl || standardUrl : standardUrl || inverseUrl;
    const [failedUrl, setFailedUrl] = useState<string | null>(null);
    const usableImageUrl = imageUrl && failedUrl !== imageUrl ? imageUrl : null;
    const usesContrastTile = Boolean(
        usableImageUrl && (
            (surface === 'dark' && ! inverseUrl)
            || (surface === 'light' && ! standardUrl)
        )
    );

    useEffect(() => {
        setFailedUrl(null);
    }, [imageUrl]);

    return (
        <span
            className={cn(
                'flex shrink-0 items-center justify-center overflow-hidden rounded-lg',
                shape === 'wide' ? wideSizeClasses[size] : sizeClasses[size],
                usableImageUrl
                    ? usesContrastTile && (surface === 'dark' ? 'bg-white/95 p-1' : 'bg-foreground p-1')
                    : surface === 'dark'
                        ? 'border border-white/15 bg-white/10 text-white'
                        : 'border bg-muted text-muted-foreground',
                className,
            )}
        >
            {usableImageUrl ? (
                <SafeImage
                    src={usableImageUrl}
                    alt={alt ?? `${participant?.name || 'Participant'} logo`}
                    className="size-full object-contain"
                    loading="lazy"
                    decoding="async"
                    onImageError={() => setFailedUrl(usableImageUrl)}
                />
            ) : (
                <span aria-hidden="true" className="text-xs font-semibold uppercase">
                    {initials(participant?.name)}
                </span>
            )}
        </span>
    );
}
