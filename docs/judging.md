# Judging setup

This covers setting up judging. The scoring interface is Phase 16, and aggregation and
advancement are Phase 17.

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
