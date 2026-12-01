import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { Search, X } from 'lucide-react';

type Props = {
    value: string;
    onChange: (value: string) => void;
    label: string;
    clearLabel: string;
    className?: string;
};

/** Search field with a leading icon and a clear button, shared by public directory pages. */
export default function PublicSearchInput({ value, onChange, label, clearLabel, className }: Props) {
    return (
        <div className={cn('relative', className)}>
            <Search aria-hidden="true" className="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-[var(--public-dark-faint)]" />
            <Input type="search" value={value} onChange={event => onChange(event.target.value)} placeholder={label} aria-label={label} className="h-11 w-full rounded-xl bg-white py-2.5 pl-10 pr-12 text-sm font-semibold" />
            {value && <Button type="button" variant="ghost" size="icon" onClick={() => onChange('')} aria-label={clearLabel} className="absolute right-0 top-1/2 size-11 -translate-y-1/2 text-[var(--public-dark-faint)]"><X className="size-4" /></Button>}
        </div>
    );
}
