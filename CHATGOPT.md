# ChatGOPT

ChatGOPT is the default landing page at `https://gopt.poker/`, also available
at `chat.html`, and the left-most main-navigation link. The introduction links
to the launch keynote. Standings remain at `index.html`. `/api/chat`
uses the OpenAI Responses API through PHP cURL. Requires PHP 8.1+, cURL, DOM,
HTTPS on production, and a separately billed OpenAI API project.

## How questions are answered

`api/chat-free.php` answers questions as one conversation. The AI reads the complete
history, official standings and published rules (about 80 KB) with every question and
writes its own answer. It can switch on the hosted Python sandbox for calculations, or
the Miley Cyrus web search, only when needed. Off-topic parts are skipped instead of
refusing the whole message. There is no separate topic classifier or output gate.

It uses `gpt-6.1-terra` with low reasoning. Private config keys: `free_model`,
`free_reasoning_effort`, `free_max_output_tokens`. At OpenAI's December 2026 prices a
plain question costs up to about 4 cents and a calculation 5 to 14 cents, so the $5 cap
covers roughly 40 to 60 calculations a month.

The earlier version, described under "Scope and calculations", still handles Consult the
Matrix. To use it for everything again, set `'engine' => 'classic'` in the private config.

`php tools/test-chat-compare.php` tests the conversational version without AI calls.
`tools/chat-compare/server.php` is a local page that asks both versions side by side,
and `tools/chat-compare/run.php` runs a fixed question set. Both cost real money.

## Private configuration

The agreed monthly API spending cap is **$5**. Create a dedicated ChatGOPT
OpenAI project and set its monthly **hard spend limit** to $5 before installing
the key; a budget alert alone does not stop spending. Provider enforcement can
lag slightly. This setting must be made in OpenAI, separately from site quotas.

From this site directory, run:

```sh
python3 tools/setup-chatgopt-key.py --server
```

The installer prompts without echo, validates the key with a tiny Responses
request, and installs private files locally and on the configured DreamHost
server with mode 0600. It preserves local limits, never prints the key, and
does not deploy the site or change OpenAI billing. Omit `--server` for local use.
Do not paste the API key into chat.

Create `gopt-chat-config.php` beside the site directory, **outside the web root**.
Alternatively set `GOPT_CHAT_CONFIG_FILE` to an absolute private path. Do not
put credentials in Git, public files, JavaScript, or an upload form.

```php
<?php
return [
    'enabled' => true,
    'api_key' => 'YOUR_OPENAI_API_KEY',
    'model' => 'gpt-6-luna',
    'ip_per_minute' => 0,
    'ip_per_day' => 50,
    'daily_tokens' => 0,
    'monthly_tokens' => 0,
    'max_output_tokens' => 1600,
    'analysis_max_output_tokens' => 4096,
    // Optional absolute path outside the web root:
    // 'store_dir' => '/home/USERNAME/gopt-chat-store',
];
```

`OPENAI_API_KEY` supplies the key if no private override is set. Disable chat
with `enabled => false`; changing the private config applies on the next request.
An unconfigured installation displays an unavailable message and makes no AI calls.
The deployment manifest includes the page, CSS, JS and credential-free API files;
it excludes private config and runtime stores. This feature is not deployed by
running tests.

## Limits and accounting

Each IP is limited to 50 questions per UTC day. The per-minute limit and daily/monthly token caps remain disabled (zero means unlimited). The separate $5 OpenAI billing cap remains. One active question per IP prevents overlapping work. Existing question counts for the day are retained when the limit is enabled.
`REMOTE_ADDR` is used, ignoring client-supplied forwarded IP headers. On a future
trusted proxy/CDN installation, configure verified real-client IP handling before
using these quotas. NAT/shared networks share a quota; VPNs can evade IP identity.
Every admitted question, including rejected questions and provider failures,
counts toward request quotas. Cross-origin browser requests are rejected, but
this does not replace quotas or prevent direct scripted requests.

When enabled, token caps include classifier, sandboxed Python analysis, answer and output-gate calls, input and output.
Before **each** call, a locked store reserves JSON request bytes plus output ceiling
and framing headroom; successful usage reports reconcile to actual total tokens.
Concurrent calls cannot spend the same allowance. Timeouts/failures retain their
reservation because billed usage is uncertain. UTC day/month boundaries reset
counters. A crashed request retains its IP lease for up to four minutes.
The private store keeps counters and salted IP hashes, never chat transcripts or
raw IPs. Client context is held in tab memory only, up to four previous pairs.
OpenAI receives the conversation and applicable public GOPT sources with
`store: false`; this is not a claim of zero provider retention.

Token caps are **not dollar caps**. Use a dedicated OpenAI project with a monthly
hard spend limit and alerts as a second control, especially if changing models.
The local cap is deliberately conservative and may reject a call early when its
worst-case reservation will not fit. Do not delete the usage store to reset quotas
unless you intend to reset the site's allowance.

## Scope and calculations (classic version)

Each question is classified before answer generation. The classifier enumerates unrelated requested topics before selecting a route, so a mixed GOPT/unrelated request is rejected as a whole. Cataloged major names are explicitly recognized as GOPT. Classifier and table-query sampling use temperature zero. Out-of-scope or mixed-topic
requests receive one fixed refusal. Accepted questions use only current canonical
CSV data or `rules.html`. Direct All Time/season table lookups use `chat-standings.php`:
the model selects a bounded table query, player filters must be mentioned in the question/context, and PHP retrieves and renders the exact
values. No generated prose or sandbox recomputation is used for these answers;
the classified request is screened once, avoiding a redundant output gate that
incorrectly refused valid statistics. Generated answers on other routes retain
the independent output scope check. Custom history analyses use OpenAI Code Interpreter:
the model writes and executes Python inside a fresh hosted sandbox with outbound
network disabled and 1 GB memory, at most five tool invocations, a 90-second
provider timeout and a 4,096-token output ceiling. Generated code never executes
on DreamHost. The sandbox receives only the public complete current history
snapshot and the public delta-locked attendance projections; it cannot update site history or access server secrets.

There is no fixed menu of data operations: filters, reshaping, pivots, date
arithmetic, streaks, rolling windows, correlations, resampling, simulations and
custom scenarios are possible within the execution limits. The full source fields
and finishers, plus authoritative nightly points and bracelet winners, are packed
losslessly into a compressed CSV envelope. Python must decode the file and assert
full tournament/night counts before calculating, so the model does not work from
an excerpt. This also reduces input-token costs compared with expanding the entire
history into the prompt. The server requires a completed Code Interpreter call
before accepting its structured answer, then runs the independent topic gate.
Unknown legacy finishing positions remain unknown. Nontrivial calculations are
instructed to cross-check results; model-generated analysis can still make mistakes.

Hosted containers have an additional fee beyond model tokens (currently $0.03 for
a 1 GB session under OpenAI's published pricing). The dedicated $5 monthly project
hard cap covers these fees as well as tokens; the site's token counters alone do
not measure container charges. Each analysis uses a fresh sandbox instead of
sharing execution state between visitors. Rules and fixed-refusal questions do
not start containers. AI scope checks are probabilistic.

Calculations mirror `gopt-data.js`, including winner-only legacy records and the
last recorded tournament finish breaking night-points ties. Like the public
standings page, aggregate points sum two-decimal nightly scores. Unknown legacy
nonwinner places remain unknown. The rules page includes a pending guest proposal;
the assistant must distinguish it from adopted rules.

Scenarios support one additional tournament with a specified finish order.
Permutations enumerate all orders of 2–8 specified players (maximum 40,320).
They use the specified season/filter starting points and retain nonparticipants
in the standings. Points ties are reported as ties, not resolved into champions.
Missing essential assumptions should prompt clarification; complex custom calculations route to Python.
Counts describe possibilities, not forecasts or equal-likelihood probabilities.

## Verification

```sh
php tools/test-chat.php
php tools/test-chat-analysis.php
php tools/test-chat-python.php
python3 tools/test-chat-weekdays.py
node tools/test-chat-parity.js
php -S 127.0.0.1:8017 router.php
```

The PHP tests cover bounded scenarios, legacy uncertainty, quota accounting and
mocked routing/gating. The parity test compares every player's all-time and
season points and bracelets against the actual existing standings implementation.
Live model behavior needs separate checks with a valid configured API key,
including GOPT questions, follow-ups, unrelated questions, mixed topics and prompt
injection. Test-only fixtures and mock responses never ship to the public API.

The analysis snapshot also includes explicit nightly hosts, major names and event
numbers, plus `front_page_all_time`: player statistics, season champions, major
summary and current delta-locked matrix projections. Hosting counts and win rates
count nights once even when a night has several tournaments. Front-page crowns
exclude the current-year season; balance is non-major bracelets + twice major
bracelets + twice crowns. Projection accuracy follows the front page’s status
definitions and latest-updated matrix per locked date. Unknown hosts are blank;
never-hosted players have a null last-hosted date and null host win rate.

The same export includes `season_standings` keyed by exact season labels. Every
row includes rounded points, night/major bracelets, attendance, and the official
last-event tiebreak field. Python must cross-check named-season results against
these rows and repair an empty filter for a known season instead of claiming the
season has no history.

Derived statistics (for example, average points per attended event) must use analysis, even when the numerator is a published table column. The input planner marks `requires_calculation`; a server guard also recognizes point averages and points-per-unit phrasing before a standings lookup. Events default to attended league nights unless the user explicitly asks for individual tournaments. The regression includes Screech: 2,450.14 / 124 = 19.76 points per attended night, plus a paraphrase, a total-points control and mixed-topic rejection.

## Standings accuracy audit and inexpensive regression checks

The October 2026 audit uses a version-8 snapshot (322 tournaments, 203 nights,
18 seasons) and browser-captured cells from every season plus the All Time tables.
Expected answers are generated from those displayed cells, independently of
ChatGOPT. `build-chat-standings-cases.py` generates 39 live-answer cases covering
standings, host identity/rates, droughts, attendance/projections, majors, nulls,
unknown players, and unrelated-topic refusal. `check-chat-standings-results.py`
compares numeric JSON results without spending tokens on another model grader.
Format/service errors are distinguished from numerical mismatches and reviewed.

Run free checks on every scoring/data-export change:

```sh
node tools/test-chat-parity.js
node tools/test-chat-front-parity.js
node tools/test-chat-standings-parity.js /path/to/current/GOPTdatav2.csv
php tools/test-chat-standings.php /path/to/audit/snapshot/GOPTdatav2.csv
python3 tools/test-chat-rendered-parity.py /path/to/audit
```

For a new live audit, use `capture-chat-standings-snapshot.py AUDIT_DIR` to download
public history and the chatbot export. Capture actual rendered table cells with
the browser controls into `rendered-pages.json`, checking every option in the
Other Seasons selector, then regenerate cases. Never overwrite the live CSV with
an older local snapshot. The live runner stops if its history hash changes.

```sh
python3 tools/build-chat-standings-cases.py AUDIT_DIR
python3 tools/test-chat-live-standings.py AUDIT_DIR
python3 tools/check-chat-standings-results.py AUDIT_DIR/live-results.jsonl
```

The default live run uses six representative smoke cases. Use `--all` only after
changes to prompts, the model, routing, standings calculations, or source schema;
use `--ids CASE ...` for failures. Refresh expected page snapshots after history
changes rather than treating old counts as current truth. Keep occasional natural
language and follow-up checks alongside the structured cases. Normal history
updates primarily need the token-free parity checks.

The CLI-only PHP runner is installed outside the web root, uses isolated counters,
and retains the same key/model and provider billing cap. It cannot be called as a
public HTTP quota bypass. Production keeps 50 questions/day/IP. Test runs have a
separate configurable ceiling (50,000 for smoke tests, 200,000 for full runs) and report per-case token
usage. No credentials or raw provider errors are included in reports. Sandboxes
are avoided for ordinary table lookups; arbitrary custom calculations still use them.

`node tools/test-chat-front-parity.js` compares the exported data against the
actual front-page JavaScript functions, including a fixture with competing matrix
versions and projection-only participants.

Unqualified wins, event wins and win rates mean night bracelets by default.
Individual tournament win statistics remain available when explicitly requested;
both units appear together only when the user asks for both or a comparison.

Miley Cyrus is an explicit allowed topic alongside GOPT. Her questions use the
hosted web-search tool (up to two calls) rather than GOPT history or the Python
sandbox. Search results and URL citations are untrusted evidence; the same
independent topic gate checks the answer before it is shown. Verified HTTPS
citations render as safe clickable links without interpreting model HTML. Search
fees count toward the unchanged $5 OpenAI project billing cap. Other unrelated
topics and requests that merely mention her to disguise unrelated work are rejected.

## In-progress Record drafts

Record now stores one active event in a private server-side store outside the webroot (`gopt-live-record-store`, overridable with `GOPT_LIVE_RECORD_STORE_DIR`). An exclusive file lock admits exactly one recorder. The recorder receives an opaque token; only its hash is stored server-side, and public reads never expose it. Updates require the token, event ID and current revision. Other visitors see the same progress read-only, refreshed every five seconds. The lock survives disconnects and reloads. Admins can take over (revoking the old token) or end recording; ended snapshots are archived privately. A successful matching history upload completes and archives the event.

ChatGOPT reads the authoritative active event on the server for every question. Client-supplied local drafts cannot replace this snapshot. The chat page shows Consult the Matrix whenever an event is active, and Record visitors can use it too. Local storage retains only the recorder session token and a fallback local draft; it is no longer the source of live status. Generated history text and admin credentials are excluded from public snapshots. Starting a night already in published history is rejected.

The API validates 2–20 distinct players, 1–10 tournaments, positive bounded
points, valid dates and unique known eliminations. Out order means first
eliminated first; remaining players fill the upper positions. All players,
including already eliminated players, remain in nightly bracelet calculations.
A snapshot whose date/season is already published triggers a review message until the recorder completes the upload flow.

For completed earlier tournaments and an unfinished final tournament, exact
bipartite rank matching tests each player’s feasible winning positions using
rounded nightly points and the final-tournament tiebreak. It proves contenders,
clinch status and necessary pairwise finishing conditions without factorial
enumeration, including 20-player fields. For multiple unfinished tournaments,
up to 100,000 combinations are enumerated exactly. Beyond that, compatible winning-completion witnesses can prove that every player still has a path to victory; otherwise conservative
point/rank bounds can rule out players or prove a clinch; remaining candidates
are explicitly provisional, never claimed to be an exact list. Necessary and
sufficient conditions are distinguished; outcome counts are not probabilities.
Custom Python analyses receive the validated draft separately from published
history, so they cannot silently add incomplete results to official standings.

Tests: `php tools/test-chat-record.php` and
`node tools/test-chat-record-parity.js` exercise validation, clinches, eliminated
players, multiple tournaments and final-order tiebreaks. The latter compares
every contender and stated finishing condition against the existing JavaScript
scorer across exhaustive four-player fixtures.

Player summaries exported to Python are keyed by canonical player name, not standings position or numeric player ID. Hosting answers must cross-check named counts against authoritative nights and retain the name, numerator and denominator together. This prevents a summary row from being attributed to a different player after sorting.

During a locked Record night, Consult the Matrix saves the current draft and opens ChatGOPT in a new tab with an automatic bracelet-scenario question. An exact all-contenders result is stated simply; otherwise the summary requests each contender and their winning conditions in separate paragraphs. The Record page stays available for continued eliminations.

Shared recording verification: `php tools/test-live-record.php` covers simultaneous starters, unauthorized and stale updates, public secret redaction, takeover/release, archival, completion against canonical history, and ChatGOPT ignoring a replacement client snapshot. Browser checks use independent localhost origins to verify public read-only progress and recorder recovery.

Single-tournament Matrix consultations use a deterministic summary: only remaining players are contenders, each must win the tournament, and the last remaining (or recorded first-place) player has clinched. They do not generate pairwise finishing combinations. Multi-tournament nights retain the existing points and tiebreak analysis.

Broad player assessments (for example, “How good is Stinky Pete?”) use a bounded performance summary with attended-night sample size. Fewer than five recorded nights receives an explicit insufficient-history qualification; larger samples remain results rather than a definitive skill judgment. The player_stats query table can combine performance, hosting and projection fields without invalid cross-table columns. Scope checks and unavailable-projection handling still apply.

Player assessments compare against the entire selected season/All Time field: competition ranks (ties preserved) for bracelets, points and attendance; bracelet win percentage and points per attended night versus appearance-weighted field baselines. Benchmarks are sum of player bracelets or points divided by sum of player-nights. They disclose the attendance effect on totals, historical/major scoring effects on points, and insufficient history for fewer than five nights. No extra model call is needed for the comparisons.
