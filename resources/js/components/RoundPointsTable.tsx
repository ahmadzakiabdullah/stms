import { useI18n } from '@/lib/i18n';

export type RoundPoints = { round: number | null; points: number }[];

export interface RoundPointsTeam {
    id: string;
    /** Short label for the column header, e.g. "FTKE". */
    label: string;
    /** Full name, shown as the header's tooltip. */
    title?: string;
    points: number;
    round_points?: RoundPoints;
}

/**
 * League points each team earned in each round (rows) with the total at the
 * bottom, like an organiser's round-by-round score sheet. Teams are columns,
 * in table order. Points follow the sport's league rules (e.g. 1 / 0.5 / 0
 * for chess), so the total row equals the league table's points.
 *
 * Renders nothing until a result is in, or when a counted fixture has no
 * round number (the rows could not add up to the total).
 */
export function RoundPointsTable({ teams, className = '' }: { teams: RoundPointsTeam[]; className?: string }) {
    const { t } = useI18n();
    const entries = teams.flatMap((team) => team.round_points ?? []);
    if (entries.length === 0 || entries.some((entry) => entry.round === null)) {
        return null;
    }

    const rounds = [...new Set(entries.map((entry) => entry.round as number))].sort((a, b) => a - b);
    const pointsIn = (team: RoundPointsTeam, round: number) => team.round_points?.find((entry) => entry.round === round)?.points;

    return (
        <div className={`overflow-x-auto ${className}`}>
            <table className="w-full min-w-max text-sm tabular-nums">
                <caption className="sr-only">{t('Points by round')}</caption>
                <thead>
                    <tr className="border-b text-xs font-semibold opacity-80">
                        <th scope="col" className="px-3 py-2 text-left">{t('Round')}</th>
                        {teams.map((team) => (
                            <th key={team.id} scope="col" className="px-2 py-2 text-center" title={team.title ?? team.label}>{team.label}</th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {rounds.map((round) => (
                        <tr key={round}>
                            <th scope="row" className="whitespace-nowrap px-3 py-2 text-left font-medium">{t('Round')} {round}</th>
                            {teams.map((team) => {
                                const points = pointsIn(team, round);
                                return <td key={team.id} className="px-2 py-2 text-center">{points ?? <span className="opacity-50" aria-label={t('Did not play')}>–</span>}</td>;
                            })}
                        </tr>
                    ))}
                </tbody>
                <tfoot>
                    <tr className="border-t-2 font-bold">
                        <th scope="row" className="px-3 py-2 text-left">{t('Total')}</th>
                        {teams.map((team) => <td key={team.id} className="px-2 py-2 text-center">{team.points}</td>)}
                    </tr>
                </tfoot>
            </table>
        </div>
    );
}
