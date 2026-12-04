/**
 * Link to one match on the schedule. The schedule loads one day at a time, so `?match=`
 * lets the server open the right day and the hash scrolls to the match.
 */
export const scheduleMatchUrl = (id: string) => `${route('public.schedule', { match: id })}#match-${id}`;
