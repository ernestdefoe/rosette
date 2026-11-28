# Rosette — notes for whoever works on this repo

Contests and game jams for Flarum 2. Scope and decisions: `~/github/scopes/contests/SCOPE.md`.
Local forum `~/Herd/rosettedev` (MySQL, prefix `rd_`), seeded by `~/github/scopes/contests/seed.php`
(fixed contest ids 1 jam/judging, 2 contest/results, 3 build-off/entries). Screens:
`~/github/scopes/garage-shots/rosette-shots.mjs`, behaviour: `rosette-behave.mjs`.

## Design rules
- A contest is a discussion; every read goes through `Access\Scope*Visibility`. Never query entries without `whereVisibleTo`.
- Phases are read from the clock (`Contest::phase()`), never stored. Steps that must happen once (judging alerts,
  results, final) are claimed with a conditional UPDATE in `Results` and run by `rosette:tick` or the first view.
- Scoring is pure (`Scoring\Scorer`, `Scoring\Placer`) and unit-tested; `Results::write()` is the only writer of places.
- Hidden entrants: the `user`/`members` relationships are hidden, and `filter[user]` skips hiding contests, so a
  profile can't unmask an entry. Keep both in step.
- Optional extensions are switched on by `Extend\Conditional` (Features flags, bound sources). Nothing checks
  `isEnabled`/`class_exists` at runtime except Rewards' class lookup for FoF Gamification's PointGrants.
- Shutter owns `/contests`: Rosette's routes are `/rosette`.
- Other extensions integrate by listening to `Event\*` (ContestFinalized has placed()/entrants()/awards()).

## Traps hit building it
- `AbstractDatabaseResource::filters()` is final and throws: list filters go through `Search\EntrySearcher`.
- A resource method named `results()` overrides core's; a property named `$events` collides with the parent's.
- flarum/testing doesn't load extension locales (raw keys come back) and caches settings once booted: set
  settings through the repository in tests.
- Mithril: an onclick arrow returning `false` cancels a submit. Use block bodies.
- Tags makes a new discussion pick a tag before posting (the composer test clicks through the tag modal).
