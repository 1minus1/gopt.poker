# Changelog

- The Record page no longer asks for a buy-in; points at stake are always 20, or 40 for a major.

- Matrices now stay open on the event day (Eastern time): players can respond, delta-lock and create matrices for today. Dates close the day after (issue #7).

- ChatGOPT now answers as one conversation: it reads the full record book, explains and gives opinions, and skips off-topic parts instead of refusing. It runs on `gpt-6.1-terra`; `'engine' => 'classic'` in the private config restores the previous version.

- Made general player assessments comparative: field ranks, normalized bracelet and point performance against appearance-weighted league benchmarks, and sample-size context.

- Fixed broad player assessments failing on mixed performance/hosting columns. Added canonical combined player queries, deterministic assessment fields and sample-size qualifications, plus natural-language and combined-stat regressions.

- Simplified Consult the Matrix for single-tournament nights: remaining players must win the tournament, eliminated players are out, and a sole survivor has clinched. Multi-tournament analysis is unchanged.

- Raised ChatGOPT’s daily per-IP question limit from 25 to 50, retaining existing daily counters and other limits.

- Fixed derived point averages being answered as total-points lookups. Calculation routing now has a required planner flag and a server guard; added Screech average/paraphrase and direct-total/scope controls.

This site uses semantic versioning. Public shorthand can use `vMAJOR.MINOR`, so
`1.0.0` is the `v1.0` release shared with the group.

## Unreleased - 2026-10-06

### Added

- ChatGOPT standings accuracy suite with expected answers captured from every
  season and All Time, independent JS/PHP parity checks, bounded private live
  tests, per-question token accounting, and a six-question smoke-test default.

- ChatGOPT page with GOPT-only question routing, published rules, current-history
  calculations and bounded finish-order scenarios; private OpenAI configuration,
  IP quotas, daily/monthly token caps, and an output scope check.

### Changed

- Direct standings answers now use validated server table queries and exact
  server-rendered values. Added authoritative per-season exports, guards against
  guessed player filters and dropped seasons, canonical host names, percentage
  denominators, and explicit mixed-topic rejection before query planning.

- Added composable, read-only ChatGOPT analysis tools for complete-history
  calendar groupings, leaderboards, rates and averages with ties and denominators.
  Removed its navigation links and added noindex while it is being evaluated.

- Prevented hiding delta-locked dates in the UI and API. Previously hidden locked
  dates are shown, and locking a hidden date reveals it without changing responses.

- Moved Matrix date controls below their dates and gave them distinct bordered
  buttons. A locked matrix shows only Unlock on its selected date; other dates
  cannot be delta-locked until it is unlocked, including stale API requests.

- Added shared Matrix row and column visibility controls. Any visitor can hide
  dates in matrices with more than two proposed dates, keeping at least one
  visible, and hide individual players. Restore buttons show below the table.
  Visibility persists for all visitors without changing responses, calculations,
  locks, or attendance timestamps. Availability saves patch only changed dates
  and preserve hidden and past responses; drafts survive visibility changes.
  Resolves #5.

- Removed IN attendance status; PROBABLE is the maximum and contributes 1 player
  to expected attendance. Updated Rules, Matrix totals, selectors, and styling.
  Legacy responses, imports, stale clients, and local previews normalize IN to
  PROBABLE. Added a locked, backed-up, idempotent migration of the live store
  that preserves matrix metadata and selected dates. Resolves #3.

- Matrix deletion now asks users to type `Yes`, preserving the named-matrix
  warning, permanent-deletion warning, and Cancel behavior. Resolves #1.
- Added guest-eligibility clarification to the October 4th Rules Update:
  standard-night guests should be approved by the host and an unofficial GOPT
  vote; Major guests are welcome and encouraged. Any suggestion that Major
  guests are required must be clarified at the SOBO vote before becoming a
  formal requirement. The entire eligibility provision remains a proposal,
  with existing bracelet and statistics wording preserved. Resolves #2.

## [1.2.0] - 2026-05-16

This is the consolidated `v1.2` changelog, capturing all changes since the
public `v1.0` release.

### Changed

- Updated completed-season ranking and season champion logic to use points,
  then bracelets, then finishing rank in the season's last event.
- Changed the recorded season champions affected by that fix: 2009-2010 from
  Coach to Moe, 2010-2011 from Masta Pussy to Siri, and 2011-2012 from Moe to
  Screech.
- Made the All Time standings table sortable by tapping any column header.
- Restored Points to the All Time standings table and removed the fixed goat
  marker from Siri's name.
- Added the weighted all-time `⚖️` column and explainer:
  non-major bracelets + 2x major bracelets + 2x season championships.
- Kept the default All Time standings order as descending total bracelets.
- Centered the All Time table headers and numeric cells.
- Reworked the all-time weighted-stat label away from `🐐 stat` to `⚖️`.
- Updated Matrix probabilities: added `IN` as 100%, changed `PROBABLE` to 75%,
  and updated the Rules page to match.
- Changed the Matrix table count from probables only to `# (PROBABLE + IN)`,
  including both `PROBABLE` and `IN` responses.
- Darkened the Matrix `IN` cell color so it is more distinct from `PROBABLE`.
- Made Record require an explicit host selection instead of preselecting a host.
- Tightened the front-page quote so it remains quoted and less likely to wrap.
- Updated the hosting drought table to show five people and exclude Norman,
  Princess Peach, and Stinky Pete.

### Added

- Added an authenticated Admin text editor for loading the current v2 history,
  editing it as CSV text, validating it, and saving it as the next data version.
- Added Host Win Rate to the All Time hosting summary.
- Added the Stinky Pete quote under the front-page logo.
- Added an explainer under the All Time standings table for `👑`, `⭕`, `🎉`,
  and `⚖️`.

### Notes

- Existing Matrix responses are preserved; stored `PROBABLE` responses now
  recalculate at 75%, while new `IN` responses count as 100%.

## [1.1.1] - 2026-05-16

This is the consolidated `v1.1` changelog, including the `1.1.0` release and
the `1.1.1` patch.

### Changed

- Re-ranked the All Time standings table by the weighted all-time stat:
  non-major bracelets + 2x major bracelets + 2x season championships.
- Removed all-time points from the first All Time standings table.
- Added the rightmost `🐐 stat` column to show that weighted ranking formula.
- Updated completed-season ranking and season champion logic to use points,
  then bracelets, then finishing rank in the season's last event.
- Updated Matrix probabilities: added `IN` as 100%, changed `PROBABLE` to 75%,
  and updated the Rules page to match.
- Made Record require an explicit host selection instead of preselecting a host.

### Added

- Added an authenticated Admin text editor for loading the current v2 history,
  editing it as CSV text, validating it, and saving it as the next data version.
- Added Host Win Rate to the All Time hosting summary.
- Added the Stinky Pete quote under the front-page logo.

### Notes

- Existing Matrix responses are preserved; stored `PROBABLE` responses now
  recalculate at 75%, while new `IN` responses count as 100%.
- The season-ranking fix changed the recorded season champions for 2009-2010
  from Coach to Moe, for 2010-2011 from Masta Pussy to Siri, and for
  2011-2012 from Moe to Screech.

## [1.1.0] - 2026-05-16

### Changed

- Re-ranked the All Time standings table by the weighted all-time stat:
  non-major bracelets + 2x major bracelets + 2x season championships.
- Updated completed-season ranking and season champion logic to use points,
  then bracelets, then finishing rank in the season's last event.
- Updated Matrix probabilities: added `IN` as 100%, changed `PROBABLE` to 75%,
  and updated the Rules page to match.
- Made Record require an explicit host selection instead of preselecting a host.

### Added

- Added an authenticated Admin text editor for loading the current v2 history,
  editing it as CSV text, validating it, and saving it as the next data version.
- Added Host Win Rate to the All Time hosting summary.
- Added the Stinky Pete quote under the front-page logo.

### Notes

- Existing Matrix responses are preserved; stored `PROBABLE` responses now
  recalculate at 75%, while new `IN` responses count as 100%.
- The season-ranking fix changed the recorded season champions for 2009-2010
  from Coach to Moe, for 2010-2011 from Masta Pussy to Siri, and for
  2011-2012 from Moe to Screech.

## [1.0.0] - 2026-05-16

### Added

- Established the public `v1.0` baseline release.
- Captured the current standings, record-entry, admin, Matrix, rules, and data-viewing site as the first versioned release.

### Notes

- Shared with the GOPT group as `v1.0`.
- Reception: they loved it.

- ChatGOPT now executes custom GOPT history analyses in a network-disabled hosted Python sandbox, with a lossless complete-history export and authoritative nightly scoring. Navigation remains hidden.

- ChatGOPT now receives all front-page All Time data, including nightly hosts, host statistics, season crowns/balance, major summaries and matrix projection accuracy. Site question/token quotas are disabled by request; the separate $5 provider billing cap remains.

- ChatGOPT defaults wins and win rates to night bracelets. Individual tournament wins are shown only when explicitly requested.

- ChatGOPT allows Miley Cyrus questions with sourced web answers while continuing to reject other unrelated topics.

- ChatGOPT reads this browser’s saved Record draft for in-progress night bracelet contention, clinching and required finishing-order questions, using exact final-tournament rank matching and conservative bounds for large multi-tournament searches.

- Corrected ChatGOPT analysis identity ambiguity: player summaries are now keyed by name, with explicit hosting count cross-checks against full nightly history.

- Added prominent Consult the Matrix action during Record nights, automatically opening a bracelet scenario summary with per-contender conditions.

- Record events now sync through one server-side recorder lock. All visitors see live progress and may consult bracelet scenarios; admins can take over or end recording. ChatGOPT reads the shared event directly and shows Consult the Matrix while active.
