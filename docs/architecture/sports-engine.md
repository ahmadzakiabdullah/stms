# Sports Engine

“Sports engine” semasa ialah model domain generik, bukannya plugin engine. `Sport` ialah katalog tenant; `SportCategory` menyimpan kategori/quota; `Tournament` memilih sports melalui `tournament_sport`; `Event` mengikat tournament, sport dan category sebelum participant, draw, fixture dan result.

Sistem tidak hardcode nama sukan tertentu dalam core workflow. Ranking MVP kini data-driven:

- ranking hanya menyediakan `points`, `win_rate` dan `medal_tally`;
- strategy menggunakan contract + registry;
- win/draw/loss points dan ordered tiebreakers boleh disimpan pada session/tournament;
- format fixture/draw bergantung pada service yang tersedia, bukan ruleset plugin lengkap.

Jangan mendakwa sokongan semua jenis sukan atau ruleset plugin lengkap. Extension baharu mesti menyimpan rule/version secara data-driven, tenant-scoped, diuji dan tidak menambah conditional nama sukan dalam controller.

## Individual scoring events

Sport boleh menetapkan `scoring_mode=individual` untuk mengaktifkan `match_scoring_events`. Setiap event jaringan memautkan result, pasukan dan `SquadMember` atlet yang aktif serta disahkan dalam roster match. Service result memvalidasi jumlah event terhadap score home/away dan controller tidak mengandungi senarai sukan hardcoded. Paparan awam hanya menunjukkan event scorer apabila data rasmi direkodkan.

## Qualification + seeded knockout

Event format `seeded_knockout` (e.g. archery: overall team ranking round, then the Mix Team Event):

1. Each confirmed entry gets one qualification score on the performance sheet (`events.performances`, same flow as timed events: record, then approve). Values are whole points, highest first (`Event::performanceKind()` = `points`, `performanceOrder()` = `desc`). The event has no group draw.
2. Once approved, `KnockoutStageService::generateSeeded()` (Matches page, "Generate seeded bracket") builds the bracket from the ranking: the top 8 play quarter-finals 1v8, 4v5, 2v7, 3v6 (`round` 1–4), or the top 4 play semi-finals 1v4, 2v3. A tie across the cut-off is refused until the scores are corrected.
3. `syncBracket()` fills the semi-finals from quarter-final winners (QF1/QF2 → SF1, QF3/QF4 → SF2), then the final and 3rd place match from the semi-finals as before. A knockout match may be recorded with the winner only, when no score was kept.
4. Placings and medals come from the final and the 3rd place match (`EventPodiumService::knockoutPlacings`), not from the qualification ranking. The public sport page shows the qualification ranking and the bracket.
