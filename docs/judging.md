# Judging setup

This covers setting up judging (Phase 15), the scoring interface (Phase 16), and
aggregation, advancement, verification and appeals (Phase 17, at the end of this file).

## Judges

Admin → *Judges* (per edition, permission `judging.manage`). Invite someone by email:

- **Unknown address:** a new account with the `judge` role is created. The invitation has a link
  to choose a password.
- **Existing account:** it gets the `judge` role, and the invitation has a sign-in link.
- **After sign-in:** judges must set up two-factor authentication before they reach `/judge`.
- **Entrants of the edition** (anything beyond a draft) cannot judge it.
- A judge can be linked to a public **jury profile** (Admin → *Jury profiles*). Entrants never
  see which judge scored what.
- Deactivating a judge keeps their past assignments but leaves them out of new ones. A judge
  who has assignments cannot be removed, only deactivated.

## Rounds

A round belongs to one category or to all categories, and has a `sequence` within that scope.

| Setting | Meaning |
|---|---|
| Stage | screening, longlist, shortlist, final (a label for reports) |
| Method | score on a scale (min–max), yes/no, or ranking |
| Judges per entry | empty = every judge sees every entry; K = each entry goes to K judges |
| Judges see | titles, captions, series statement (captions can reveal the author) |
| Advance rule | top N, top %, minimum score or manual; applied when the round is finalised (Phase 17) |
| Opens / closes | in the edition's timezone; the close date is the judges' deadline |

**Which entries go in:**

- **First round of a scope:** the *submitted* entries. Drafts, carts, and rejected, disqualified
  or withdrawn entries are excluded.
- **Later rounds:** the entries marked as advanced (`round_entries.advanced_at`) in the previous
  round of the same scope. They must still be submitted, so an entry disqualified in between
  drops out.

**Status:** `draft → open → closed → finalized`. A closed round can be reopened; a finalised
round never changes.

- **Opening** needs assignments, and emails each judge who has entries in the round (only the
  first time it opens).
- **Assignments** and the round's configuration can only change while the round is a draft.

## Assignments

`App\Actions\Judging\GenerateAssignments` can be re-run until the round opens. Each run replaces
the previous assignments.

- **Without K:** every active judge gets every entry.
- **With K:** entries are taken in a random order fixed by the round's seed. Each entry goes to
  the K eligible judges with the fewest entries so far; ties are broken by a seeded judge order.
  Without conflicts, every entry gets exactly K judges and judge loads differ by at most one.
  Re-running with the same entries, judges and conflicts gives the same result.
- **Shortfalls:** if conflicts leave fewer than K eligible judges for an entry, the entry is
  reported so the admin can add judges.

## Conflicts of interest

A conflict covers either an **entrant** (all their entries in the edition) or a **single entry**.
It is declared by an admin (Admin → *Conflicts of interest*) or by the judge (Phase 16 interface).

- Judges are never assigned their **own entries**.
- Declaring a conflict removes the judge from affected entries in *draft* and *open* rounds.
- In K rounds, the entry is handed to the least-loaded eligible judge who is not already on it.
- Closed and finalised rounds are not changed.

## Judging interface (`/judge`)

**Access.** Judges reach only *open* rounds of editions they judge, and only their own assignments
(`App\Services\Judging\JudgeAccess`). Everything else returns 404. Scores lock when the round closes.

**Blind contract.** Every entry payload goes through `App\Http\Resources\JudgeEntryResource`. It
contains only:

- the assignment id and the public entry code;
- the category name;
- title, captions and series statement, where the round allows them;
- the image aspect ratio;
- short-lived signed preview and thumbnail URLs;
- the judge's own score.

Judges are never sent user ids, names, emails, countries, file names, EXIF, order or upload ids.
In the judging area the shared `auth` prop is reduced to the judge's own id and name.
`tests/Support/BlindContract.php` (`assertBlind()`) checks every judge endpoint for forbidden keys
and for entrants' personal data.

**Viewer.** The viewer shows one entry at a time. Press `?` to see the keyboard shortcuts:

| Key | Action |
|---|---|
| ← → | previous / next entry |
| 1–9, 0 = 10 | score (two digits on scales above 10) |
| Y / N | yes / no rounds |
| Backspace | clear the score |
| S | skip |
| C | comment |
| R | flag for the chair |
| Z | zoom to 100% and pan |
| F | fullscreen |
| ↑ ↓ | images of a series |
| G | virtualised grid |
| A | auto-advance to the next unscored entry, on or off |

- **Filters:** all, unscored, scored and flagged.
- **Paging and preloading:** entries load 100 per page in a per-judge stable order. The next
  three images are preloaded, and signed URLs are refreshed when they expire.

**Saving.** Scores save optimistically:

1. Every change goes to a localStorage queue.
2. Everything pending is sent in one batch (`PUT /judge/rounds/{round}/scores`).
3. Failed sends are retried with backoff, and again when the browser comes back online.
4. Each change carries its client time as `revision`, so an old retry can never overwrite a
   newer score.

The header shows *All saved*, *Saving…*, *Retrying* or *Offline*.

**Other pages:**

- **Ranking rounds:** a drag-to-order board (or ▲ ▼ buttons), saved as positions.
- **Chair review:** entries any judge flagged, with the judges' notes. Entrants stay anonymous.
- **Summary:** the judge's own progress and score distribution.
- **Conflicts:** a judge who recognises an entry declares a conflict from the viewer. The entry
  moves to another judge (Phase 15 rules).

**Limits and logging.**

- Rate limit: `judge-api`, 600 requests per minute per judge.
- `judge_activity` counts requests and saved scores per judge, round and day. Individual image
  views are not logged.

**Tested:**

- **Keyboard:** 200 entries scored with the keyboard only, in a headless browser against the demo.
  All 200 were saved, with the flag and the comment.
- **Dev server:** on the local single-threaded `php artisan serve` / `php -S`, preview images are
  served through PHP and slow down saving. In production, images come straight from R2.

## Results and advancement (Phase 17)

`Admin → Judging rounds → a round → Results` shows the ranking. It is not blind: it lists
thumbnails, photographers, each judge's score, ties, missing scores and the cut line.

**Aggregation** (`App\Services\Judging\ScoreAggregator`, set per round):

| Method | Result |
|---|---|
| Score (scale) | mean, sum or trimmed mean (drops the highest and lowest once there are 4 or more scores) |
| z-score normalisation (option) | each judge's scores become `(value − judge mean) / judge sd` first, so strict and generous judges weigh the same; sd 0 → 0 |
| Yes / no | the number of yes votes |
| Rank | Borda count: a judge who ranks n entries gives n − position points |

Ranking uses competition ranks (1, 2, 2, 4). Tied entries share a tie group, and unscored
entries come last. Only scores of judges who are still assigned are counted.

**The advance rule** (`AdvanceSelector`): top N, top % (rounded up), a minimum score, or
manual. Everything tied at the cut line goes through (the page warns about it). Staff can
include or exclude any entry by hand; this needs a reason and is logged.

**Advancing** (`AdvanceRound`) stores `final_score` / `final_rank`, marks the selected
entries `advanced_at`, finalises the round, and fills the next draft round of the same
scope. When scores are missing, it needs a written reason (kept in the activity log).
`Export CSV` downloads the full ranking, including per-judge scores and overrides, as
UTF-8 with a BOM so Excel opens it correctly.

Disqualifying or rejecting an entry removes it from every draft, open or closed round
of the edition. Finalised rounds keep it as history.

## Verification

Shortlisted entrants can be asked for proof: the original file, the RAW file, frames shot
before and after, a model or property release. You ask from the results page (tick the
entries; the advancing ones start ticked) with a due date and a message. The entrant gets
the `verification.requested` email with a link to `/account/verification/{id}`.

- Files upload straight to private storage under `verification/{year}/{user}/`. RAW
  formats (NEF, CR2/CR3, ARW, DNG, RAF, ORF, RW2…), JPEG, TIFF, PNG, HEIC and PDF are
  accepted, up to `UPLOADS_VERIFICATION_MAX_MB` (default 400 MB) and 20 files. These
  endpoints stay open after entries close. They are never cleaned up as unattached uploads.
- Staff review the files on `Admin → Verification`: the entered image next to the files,
  an EXIF comparison with differences highlighted, and download links. Downloads are
  10-minute signed URLs and are logged.
- **Verified** tells the entrant (`verification.accepted`). **Failed** disqualifies the
  entry with the reason, which is emailed.
- `verification:expire` (hourly) marks overdue requests **Expired**. They stay on the
  "decide" list: staff choose whether to disqualify.

## Appeals

An entrant can appeal a disqualification once, within `contest.appeal_days` (14) days,
from `My Entries`. Staff decide on `Admin → Appeals`. **Upheld** restores the entry, and
the entrant gets the `appeal.decided` email either way. Both steps are in the activity log.
