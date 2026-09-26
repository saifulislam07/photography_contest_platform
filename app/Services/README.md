# Services

Long-lived, reusable collaborators that are not a single operation:
calculators, gateways, API clients, resolvers (e.g. `PriceCalculator`, `CurrentEdition`, `GatewayManager`).

- Stateless where possible; register as singletons in a service provider when they cache.
- Depend on interfaces for external systems so tests can swap fakes.
- Pure domain logic (like pricing) must be side-effect free and fully unit-tested.
