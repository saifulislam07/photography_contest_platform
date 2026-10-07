# People's Choice public voting (Phase 22)

A public vote on a pool of entries, decided by confirmed email votes and hard to manipulate.
Admin: **Results → People's Choice** (per edition). Public: `/vote`, `/vote/{round}`, `/vote/{round}/{code}`.

## Lifecycle

| Step | What happens |
|---|---|
| Create (draft) | Name, introduction, pool, dates (edition timezone), votes per voter and category (default 1), show live counts (default off), name photographers before the results (default off), the prize it decides. |
| Pool | *Shortlisted* (result stage ≥ shortlisted), *Finalists* (≥ finalist) or *Hand-picked* (staff tick entries past screening — compute results first so they appear). Stage pools are taken from the current results when the vote opens; the pool is fixed from then on. |
| Open | `OpenVotingRound` refuses while any judging round of the pool's entries is not finalized (`JudgingGuard`: the edition's all-category rounds plus the rounds of every category in the pool) — judges never see public favourites of work they are still scoring. Builds watermarked WebP images (`BuildVotingImages`) and emails every photographer in the pool their link (`NotifyVotingEntrants`, once per entry). With a later opening date the vote stays hidden and `voting:sync` sends the emails when it starts. |
| Voting | Visitor enters an email (+ Turnstile) → `RequestVote` stores an unconfirmed vote and emails a link → the link opens a page with a *Confirm my vote* button → `ConfirmVote` counts it. |
| Close | Automatically when `closes_at` passes (`voting:sync`, every minute) or by staff. Unconfirmed votes can no longer be confirmed. A closed vote can be reopened after moving the closing date forward. |
| Prize | Ranking & prize: the entry with the most votes (ties: staff choose among the leaders) receives the round's prize via `AwardPeoplesChoice` — an ordinary `Award`, so results, certificates, payouts and the winners gallery treat it like any prize. The jury's award screen cannot assign it. It does not block publishing the results and may be given afterwards (the winner is then emailed and a payout opened). |

## Rules for a vote to count

- Confirmed from the emailed link within `voting.token_hours` (24) while the vote is open.
- One vote per email address and category (or `votes_per_voter`). Addresses are normalised
  (lower case, `+tags` removed, Gmail dots ignored), so aliases of one mailbox count once.
  The limit holds under concurrency: each confirmed vote takes a *slot* (1..N) and
  `unique(round, category, email_hash, slot)` rejects a second one.
- Not voided by staff. Results are always `count(confirmed and not voided)` per entry
  (`VoteTally::recount`, one atomic `UPDATE` after every confirmation, void and restore).
- Entries withdrawn or disqualified after opening drop out of the pages and the ranking.

## Anti-fraud

| Measure | Where |
|---|---|
| Turnstile on the vote form | route middleware `turnstile` |
| 5 requests/min and 40/hour per IP | named limiter `votes` (`config/voting.php → rate_limits`) |
| 4 confirmation emails per address and hour | `RequestVote` (stops using the form to flood an inbox) |
| Disposable mailbox domains (and their subdomains) refused | `config/voting.php → disposable_domains` — keep the list maintained |
| Same answer whether an address already voted | only the mailbox owner learns it, on the confirmation page |
| Confirmation by button, not by opening the link | mail scanners that prefetch links cannot confirm votes |
| Cluster flags (`VoteScanner`, after confirmations and every 10 min) | *Same IP* — ≥ 5 different voters cast or confirmed from one IP; *Same network* — ≥ 15 voters in one /24 or /48; *Burst* — ≥ 10 votes for one entry within 10 min; *Repeated browser* — ≥ 8 votes for one entry from one user-agent that are also ≥ 50 % of its votes (common browser versions are shared by many real voters, so a count alone means nothing); *No browser signature* |
| Review screen | Fraud review: flag counts, largest clusters (IP, network, bursts), filters by hash; select votes → **Void** (reason required), **Keep** (reviewed, still counts) or **Restore** (reason required). Every action is logged (`activity_log`, log `voting`) with the reason, the votes and the entries. |

Flags never remove a vote by themselves: a family on one connection or a university network
is legitimate. Thresholds are in `config/voting.php → flags`.

## Privacy

No plain email or IP address is stored — see *People's Choice voting* in
[privacy-data-map.md](privacy-data-map.md). `VOTING_HASH_KEY` (default `APP_KEY`) salts the
hashes; set it once, since changing it makes earlier voters unrecognisable.

## Public pages

- `/vote` redirects to the running vote (or the latest public one), else shows "no vote right now".
- Round page: introduction, countdown, how to vote, category sections with the photographs uncropped
  in a stable shuffled order (no entry wins the top spot by its code), "Your vote" marks for this
  browser, live counts only if enabled, the winner once the prize is given **and** the edition's
  results are published (embargo).
- Entry page: the photograph(s) with lightbox, statement, vote form, share links.
- Menu link *Vote* and a home-page band while a vote is taking votes (`peoplesChoice` shared prop,
  cached 60 s).

## Tests

`tests/Feature/Voting/PublicVotingTest.php` — judging guard, pools, entrant emails, confirmation,
duplicates and aliases, the slot index, disposable domains, IP limit, stored hashes only, expiry
and closing, anonymity until results, flags, voiding recounts, the prize before and after
publishing, admin permissions, retention.
