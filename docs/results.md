# Results, awards and certificates

Phase 18 turns the judging into published results. Admin → *Results & awards*
(`/admin/editions/{edition}/results`) has four tabs: Overview, Entry results, Awards and
Certificates. Prize payouts are under Sales.

## The embargo

Nothing about results reaches entrants or the public until they are **published**
(`editions.results_published_at`):

- the user panel's Results page lists entries without stage, rank, score or award;
- the results emails and certificate jobs do nothing;
- `/verify/{code}` returns 404 for editions that are not published;
- the entry list and dashboard carry no result data.

The results *phase* (dates) and publishing are separate. An edition can be in the results
phase and still be embargoed. Publishing moves an edition that is still earlier in its
lifecycle into the results phase.

## Entry results

`App\Actions\Results\ComputeResults` works out every **submitted** entry's stage:

| Reached by | Stage |
|---|---|
| Being in a screening round only | not selected |
| Being in a longlist round, or advancing out of screening | longlisted |
| Being in a shortlist round, or advancing out of a longlist round | shortlisted |
| Being in a final round, or advancing out of a shortlist round | finalist |
| An award at level *honorable mention* | honorable mention |
| An award at level *winner* | winner |

- Rank and score come from the furthest round the entry was in. Award holders are ranked
  by their best prize.
- Results are recomputed after every round advance and every award change. The Overview
  tab also has a *Recompute* button.
- Staff can override a stage up to *finalist*, with a reason. Overrides survive
  recomputing. Wins come only from awards.
- Entries that are disqualified or withdrawn lose their result.

## Awards

Each prize goes to one entry: a finalist of the prize's category, or any finalist for
overall prizes. Each award has a level (winner or honorable mention) and a translatable
jury citation.

- By default an entry can hold one award. The edition setting *An entry may hold more than
  one award* allows more, for example a category winner that also wins a sponsor award.
- After publishing, only the citations can change.

## Publishing

The checklist on the Overview tab must be complete:

1. every judging round is finalized;
2. every verification request is decided;
3. every appeal is decided;
4. every prize is assigned;
5. every award has a citation.

There is also an optional reminder that the certificate designs are set up.

*Publish results now* (needs `results.publish`), or a scheduled moment, then does this:

1. computes the final results and opens a payout for every cash prize;
2. sets `results_published_at` and moves the edition into the results phase;
3. fires `ResultsPublished`, which starts two background jobs:
   - `SendResultEmails` (mail queue) sends every entrant one `results.published` email
     with the stage of each entry. Scores are included only with the edition setting
     *Show judges' scores*. Award holders also get `results.winner`, with a link to enter
     payment details. `entry_results.notified_at` prevents duplicate emails.
   - `IssueCertificates` queues one `GenerateCertificate` job per entry.

`results:publish-scheduled` runs every minute. If the checklist is not complete at the
scheduled moment, nothing is published, the schedule is cleared and the activity log
records why.

## Certificates

| Stage | Certificate |
|---|---|
| winner | Winner |
| honorable mention | Honorable mention |
| finalist | Finalist |
| shortlisted | Shortlist |
| longlisted / not selected | Participation (only with the edition setting *Issue participation certificates*) |

- **Design:** each type has a design per edition, edited in admin with a live preview (the
  PDF opens in a new tab). A design sets:
  - the heading and body, with `{{name}}`, `{{entry_title}}`, `{{category}}`, `{{award}}`,
    `{{edition}}`, `{{date}}` and `{{code}}`;
  - A4 landscape or portrait;
  - font and colours;
  - an optional full-page background (PNG or JPG);
  - element positions in mm;
  - up to three signatures (name, title, image).
- **The PDF:** rendered with dompdf and stored on the private `local` disk under
  `certificates/{year}/{code}.pdf`. It carries a QR code that links to `/verify/{code}`.
- **The code:** a 10-character code without ambiguous characters. The verification page
  shows the recipient, edition, photograph, category, award and date.
- **Revocation:** disqualifying an entry revokes its certificates, and the page then says so.
  Restoring the entry reinstates them.
- **Regenerating:** *Regenerate all* re-renders every certificate with the current designs.
  The codes stay the same.

## Prize payouts

A payout is created for every award whose prize has cash. Its states are: waiting for
details → details received → processing → paid (or failed).

- **The winner:** enters the payment details at `/account/payouts/{id}`. The methods are
  Wise, Payoneer, bank transfer, bKash and other, each with its own fields.
  - Details are stored with Laravel's `encrypted:array` cast.
  - The browser only ever gets them back masked.
  - They can be changed until the payment starts, or after it fails.
- **Finance:** has `payouts.view` (the list) and `payouts.manage` (details and updates).
  - Opening the details page is logged.
  - Marking a payout as paid needs a transfer reference.
  - Every status change emails the winner (`payout.status`).
  - The activity log never contains the details.
- **Account deletion:** the details are deleted, and the amount, status and reference are
  kept (see `docs/privacy-data-map.md`).
