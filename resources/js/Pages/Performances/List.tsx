import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDate, useI18n } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { Eye, Timer } from 'lucide-react';

type TimedEvent = {
    id: string;
    slug: string;
    name: string;
    tournament: string | null;
    sport: string | null;
    category: string | null;
    start_date: string | null;
    end_date: string | null;
    confirmed_count: number;
    recorded_count: number;
    approved_at: string | null;
    can_record: boolean;
};

export default function PerformancesList({ events }: { events: TimedEvent[] }) {
    const { t, locale } = useI18n();

    const status = (event: TimedEvent) => {
        if (event.approved_at) return <Badge className="bg-emerald-600 text-white hover:bg-emerald-600">{t('Official')}</Badge>;
        if (event.recorded_count > 0) return <Badge variant="secondary">{t('Times being entered')}</Badge>;
        return <Badge variant="outline">{t('Not started')}</Badge>;
    };

    const dates = (event: TimedEvent) => {
        if (!event.start_date) return '—';
        const start = formatDate(event.start_date, locale);
        return event.end_date && event.end_date !== event.start_date ? `${start} – ${formatDate(event.end_date, locale)}` : start;
    };

    return (
        <AuthenticatedLayout
            header={
                <h2 className="flex items-center gap-2 text-xl font-semibold leading-tight">
                    <Timer className="size-5" /> {t('Timed Results')}
                </h2>
            }
        >
            <Head title={t('Timed Results')} />

            <Card className="border-border shadow-sm">
                <CardHeader className="p-4 sm:p-6">
                    <CardTitle className="text-base">{t('Timed Results')}</CardTitle>
                    <CardDescription>{t('Enter the times or scores for each timed event (e.g. cycling, kayak).')}</CardDescription>
                </CardHeader>
                <CardContent className="p-0 sm:p-0">
                    {events.length === 0 ? (
                        <p className="p-6 text-sm text-muted-foreground">{t('No timed events for your sports yet.')}</p>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{t('Event')}</TableHead>
                                        <TableHead>{t('Date')}</TableHead>
                                        <TableHead className="text-center">{t('Times recorded')}</TableHead>
                                        <TableHead>{t('Status')}</TableHead>
                                        <TableHead className="text-right" />
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {events.map((event) => (
                                        <TableRow key={event.id}>
                                            <TableCell>
                                                <div className="font-medium">{event.name}</div>
                                                <div className="text-xs text-muted-foreground">
                                                    {[event.sport, event.category, event.tournament].filter(Boolean).join(' · ')}
                                                </div>
                                            </TableCell>
                                            <TableCell className="whitespace-nowrap text-sm">{dates(event)}</TableCell>
                                            <TableCell className="text-center tabular-nums">
                                                {event.recorded_count}/{event.confirmed_count}
                                            </TableCell>
                                            <TableCell>{status(event)}</TableCell>
                                            <TableCell className="text-right">
                                                <Link href={route('events.performances', event.slug)}>
                                                    {event.can_record && !event.approved_at ? (
                                                        <Button size="sm">
                                                            <Timer className="mr-1 size-3" /> {t('Enter times')}
                                                        </Button>
                                                    ) : (
                                                        <Button size="sm" variant="outline">
                                                            <Eye className="mr-1 size-3" /> {t('View times')}
                                                        </Button>
                                                    )}
                                                </Link>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </CardContent>
            </Card>
        </AuthenticatedLayout>
    );
}
