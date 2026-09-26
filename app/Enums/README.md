# Enums

Backed PHP enums for every fixed set of values (`EditionPhase`, `EntryStatus`, ...).

- String-backed, lowercase snake_case values (they are stored in the database).
- Cast on models via `$casts` / `casts()`.
- Put behaviour on the enum: `label()`, `acceptsSubmissions()`, `isPublic()`.
- Never compare raw strings in business logic — compare enum cases.
