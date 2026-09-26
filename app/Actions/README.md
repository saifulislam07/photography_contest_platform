# Actions

One class = one business operation (e.g. `CloneEdition`, `CompleteOrder`).

- Name with a verb: `CreateEntry`, `AdvanceRound`.
- A single public `handle(...)` method; dependencies via constructor injection.
- Resolve from the container: `app(CreateEntry::class)->handle($data)`.
- Actions own transactions, authorization-independent rules, events and activity logging.
- Controllers, commands and jobs call Actions; Actions never read the `Request`.
- Group by domain in sub-namespaces when a domain grows: `App\Actions\Payments\CompleteOrder`.
