# Data (DTOs)

Typed, immutable data carriers passed between layers (`CartSummary`, `PriceBreakdown`, `SeoData`).

- `final readonly class` with promoted constructor properties.
- Named static constructors for building from models/requests: `fromModel()`, `fromArray()`.
- `toArray()` when the DTO is sent to Inertia or stored as a JSON snapshot.
- No database access and no side effects.
