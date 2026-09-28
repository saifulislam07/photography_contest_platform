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
