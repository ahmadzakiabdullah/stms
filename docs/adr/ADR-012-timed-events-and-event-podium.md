# ADR-012: Timed events and a single source of event placings

**Status:** Accepted
**Date:** 2026-12-02

## Context

Some events (e.g. cycling) are not decided by head-to-head matches but by the
fastest recorded time. The data model only had matches and results, and medals
were derived in two places (`MedalTallyRankingStrategy` and
`PublicPortalService::buildMedalsDirectory`) from the final and 3rd-place
matches only, so league-only events also awarded no medals.

## Decision

- A new event format `timed`. Each confirmed participant may have one
  `event_performances` row: `value` (integer milliseconds, so ordering is exact),
  `status` (`ok`, `dnf`, `dns`, `dq`) and notes. `events.performance_order`
  (`asc` default, `desc`) makes the direction configurable per event.
- Ranks are computed, never stored (`PerformanceService::rank`): equal values
  share a rank (1, 2, 2, 4); rows without a finishing time are unranked.
- Approval is per event (`events.performances_approved_at/by`), mirroring the
  result workflow: approved results are frozen, public and award medals;
  withdrawing approval needs a reason and is logged.
- `EventPodiumService` is the single source of official placings for every
  format (knockout final/bronze, completed single-group league, approved timed
  results). Both medal computations use it.

## Addendum (2026-12-02): double-elimination playoff

A single-group league can be followed by a 4-team double-elimination playoff
(`DoubleEliminationService`). The bracket is declared as data (slot, stage,
sources: league rank, winner or loser of another slot); fixtures are matched by
stage and order within the stage. Results move teams automatically, and the
service supplies placeholders and official placings to `EventPodiumService`.
The new stages are part of `KnockoutStageService::KNOCKOUT_STAGES`, so moving
a team between groups never deletes them.

## Consequences

- Timed events have no draw: the draw endpoints redirect to the times page.
- The medal tally adds rows for medallists with no match results.
- Follow-ups: multiple attempts/heats (best of), non-time units, and
  participant-less schedule items (track preparation, registration).
