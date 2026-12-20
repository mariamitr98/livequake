# LiveQuake — Software Architecture

## 1. Introduction

LiveQuake is a real-time earthquake monitoring application designed as a modular Laravel monolith.

The application demonstrates practical software engineering principles through external API integration, relational data persistence, automated synchronization, reactive user interfaces, real-time communication, and automated quality assurance.

## 2. Architectural Principles

The architecture is based on the following principles:

- Separation of concerns.
- Single responsibility.
- Dependency injection.
- Reusable business logic.
- Idempotent data synchronization.
- Database-backed querying.
- Event-driven client updates.
- Automated verification.
- Minimal infrastructure complexity.

A modular monolith was selected instead of microservices to reduce deployment complexity while maintaining clear boundaries between application responsibilities.

## 3. System Architecture

```mermaid
flowchart TB
    subgraph External
        USGS[USGS API]
    end

    subgraph Laravel
        Scheduler[Scheduler]
        Command[Sync Command]
        Ingestion[EarthquakeService]
        Query[EarthquakeQueryService]
        Statistics[EarthquakeStatisticsService]
        Controller[EarthquakeController]
        Component[Livewire Dashboard]
        Event[EarthquakesSynced]
    end

    subgraph Infrastructure
        DB[(PostgreSQL)]
        Redis[(Redis)]
        Reverb[Reverb Server]
    end

    subgraph Browser
        Table[Livewire Table]
        Map[Leaflet Map]
        Charts[Chart.js]
        Echo[Laravel Echo]
    end

    Scheduler --> Command
    Command --> Ingestion
    Ingestion --> USGS
    Ingestion --> DB
    Ingestion --> Event
    Event --> Reverb
    Reverb --> Echo
    Echo --> Table
    Echo --> Map
    Echo --> Charts
    Table --> Component
    Component --> Query
    Map --> Controller
    Charts --> Controller
    Controller --> Query
    Controller --> Statistics
    Controller --> DB
    Query --> DB
    Statistics --> DB
    Scheduler --> Redis
    Controller --> Redis
```

### 3.1 Docker Deployment Architecture

LiveQuake uses Docker Compose to provide a reproducible, multi-service deployment environment. The Laravel application remains a modular monolith, while infrastructure responsibilities are separated into dedicated containers.

```mermaid
flowchart TB
    Browser[Browser]

    subgraph Docker["Docker Compose Network"]
        Nginx[Nginx]
        App["PHP-FPM / Laravel"]
        Reverb[Laravel Reverb]
        Scheduler[Scheduler]
        Init["Initialization Service"]
        DB[(PostgreSQL)]
        Redis[(Redis)]

        Nginx -->|FastCGI| App
        Nginx -->|WebSocket proxy| Reverb

        Scheduler --> DB
        Scheduler --> Redis
        App --> DB
        App --> Redis
        App --> Reverb
        Init -->|Migrations and setup| DB
    end

    Browser -->|HTTP| Nginx
    Browser <-->|WebSocket| Nginx
```

#### Service Responsibilities

| Service | Responsibility |
| --- | --- |
| Nginx | Public HTTP entry point, static asset delivery, FastCGI forwarding, and WebSocket reverse proxying. |
| App | Runs Laravel through PHP 8.5-FPM and handles HTTP requests and application logic. |
| PostgreSQL | Persistent relational storage for earthquake records. |
| Redis | Cache, rate-limiting support, and scheduler locks. |
| Reverb | Handles real-time WebSocket connections and earthquake update broadcasts. |
| Scheduler | Runs Laravel scheduled tasks, including periodic USGS synchronization. |
| Init | Performs first-start initialization, prepares application secrets, and runs database migrations. |

The application, Reverb, and Scheduler use the same application image but run as separate services with different responsibilities.

#### Networking and Persistence

All services communicate over an internal Docker network. Nginx is the only service that publishes an HTTP port to the host. PostgreSQL, Redis, PHP-FPM, and Reverb are not directly exposed through host ports.

The default HTTP binding is `127.0.0.1:8080`, keeping the local development deployment accessible only from the host machine unless the binding is explicitly changed.

Docker volumes preserve PostgreSQL data, Redis data, and Laravel storage across container recreation. The initialization process stores generated application secrets in Laravel private storage so they remain available across restarts.

#### Execution Model

The Scheduler runs periodic synchronization tasks. Earthquake updates are broadcast synchronously through the application event flow and Reverb, so a separate queue worker is not required by the current architecture.

The initialization service is a one-time setup step; the application services start after initialization has completed.

The default configuration is intended for local development. A public deployment requires appropriate secrets, network exposure, firewall rules, and HTTPS configuration.

## 4. Application Layers

### 4.1 Presentation Layer

The presentation layer consists of Blade templates, Livewire components, Flux UI, Tailwind CSS, and JavaScript visualization libraries.

Livewire manages the interactive earthquake table, while Leaflet and Chart.js manage geographic and statistical visualizations.

This hybrid approach uses each technology for the responsibilities it handles most effectively.

### 4.2 HTTP Layer

`EarthquakeController` exposes earthquake data through REST API endpoints.

Its responsibilities include:

- Handling HTTP requests.
- Delegating business operations.
- Returning JSON responses.
- Providing a bounded map dataset.

Statistical calculations and reusable paginated queries are delegated to dedicated services.

### 4.3 Service Layer

The service layer separates business logic from HTTP controllers and UI components.

| Service                     | Responsibility                                          |
| --------------------------- | ------------------------------------------------------- |
| EarthquakeService           | External API integration and earthquake synchronization |
| EarthquakeQueryService      | Filtering, ordering, and pagination                     |
| EarthquakeStatisticsService | Statistical aggregation                                 |

Laravel's service container resolves service dependencies through dependency injection.

This allows application logic to be reused across controllers, commands, Livewire components, and automated tests.

### 4.4 Persistence Layer

The `Earthquake` Eloquent model represents stored seismic events.

PostgreSQL provides relational persistence, data constraints, timestamp handling, and database-side aggregation.

## 5. Database Design

### 5.1 Earthquakes Table

| Column          | Type                     | Constraint      |
| --------------- | ------------------------ | --------------- |
| id              | Big integer              | Primary key     |
| usgs_id         | VARCHAR(100)             | Unique          |
| magnitude       | DECIMAL(5,2)             | Nullable        |
| place           | VARCHAR(255)             | Nullable        |
| latitude        | DECIMAL(9,6)             | Required        |
| longitude       | DECIMAL(9,6)             | Required        |
| depth           | DECIMAL(8,3)             | Required        |
| tsunami         | Boolean                  | Required        |
| significance    | Integer                  | Required        |
| status          | VARCHAR(30)              | Required        |
| url             | Text                     | Required        |
| occurred_at     | Timestamp with time zone | Indexed         |
| usgs_updated_at | Timestamp with time zone | Required        |
| created_at      | Timestamp with time zone | Laravel-managed |
| updated_at      | Timestamp with time zone | Laravel-managed |

Earthquake occurrence and USGS update timestamps use millisecond precision.

### 5.2 Database Indexing

The primary key uniquely identifies each internal database record.

The unique constraint on `usgs_id` prevents duplicate external earthquake identifiers and supports synchronization through upsert operations.

The index on `occurred_at` supports chronological ordering and time-based queries.

Additional indexes should be introduced based on measured query performance rather than speculative optimization.

### 5.3 Data Integrity

Database constraints enforce required values and unique identifiers.

Eloquent attribute casts provide consistent representations of decimal values, timestamps, booleans, and integers.

The application uses UTC for stored earthquake timestamps and time-based statistical calculations. Presentation layers convert occurrence times to the appropriate display timezone, including UTC and Greece local time (`Europe/Athens`).

### 5.4 Supporting Tables

The application also includes Laravel infrastructure migrations for:

- Cache storage.
- Queue jobs.
- Database sessions.

The default environment configuration uses Redis for caching and queues, and PostgreSQL for sessions.

## 6. Earthquake Synchronization

### 6.1 Synchronization Lifecycle

```mermaid
sequenceDiagram
    participant S as Scheduler
    participant C as SyncEarthquakes
    participant E as EarthquakeService
    participant U as USGS API
    participant D as PostgreSQL
    participant R as Reverb
    participant B as Browser

    S->>C: Execute synchronization
    C->>E: Synchronize latest events
    E->>U: Request earthquake data
    U-->>E: GeoJSON response
    E->>E: Validate and process records
    E->>D: Begin transaction
    E->>D: Upsert earthquake records
    D-->>E: Persistence result
    E->>D: Commit transaction
    opt Records processed successfully
        E->>R: Broadcast EarthquakesSynced
        R-->>B: Notify connected clients
    end
    E-->>C: Synchronization result
```

The synchronization service converts external earthquake data into the application's internal database representation.

The service retrieves GeoJSON data from the USGS Earthquake Hazards Program and processes the returned features.

The synchronization process includes:

- HTTP requests with a 20-second timeout.
- Up to 3 retry attempts with a 500 ms delay.
- Validation and transformation of incoming records.
- Skipping incomplete records.
- Deduplication of incoming records by USGS identifier.
- Database upserts in batches of up to 500 records.
- Transactional database persistence.

Using the USGS identifier as a stable external key allows existing earthquake records to be updated instead of duplicated.

After the database transaction completes successfully, the service dispatches an `EarthquakesSynced` event when records have been processed.

The event is dispatched by `EarthquakeService`, not by the synchronization command.

### 6.2 Task Scheduling

The synchronization command is registered in `routes/console.php`.

```php
Schedule::command('earthquakes:sync')
    ->everyMinute()
    ->withoutOverlapping(5);
```

The command runs every minute.

The overlapping execution lock has a five-minute expiration period, reducing the risk of concurrent scheduled synchronization runs.

This lock applies to scheduled executions and should not be interpreted as a universal lock for every possible invocation of the command.

The command fetches 100 records by default. Its requested limit can be customized, up to a maximum of 1,000 records.

For example:

```bash
php artisan earthquakes:sync --limit=500
```

### 6.3 External API Independence

Dashboard requests query the local database instead of contacting USGS directly.

This reduces external API traffic, provides consistent query behavior, and allows previously stored data to remain accessible during temporary external service failures.

The stored dataset reflects synchronized records and should not be considered a complete historical earthquake archive.

The dashboard refresh button reloads stored data and does not initiate a new USGS request.

## 7. Real-Time Communication

LiveQuake uses Laravel Reverb and Laravel Echo to notify connected browsers when synchronization completes.

### Event Contract

| Property             | Value                            |
| -------------------- | -------------------------------- |
| Event class          | EarthquakesSynced                |
| Broadcast interfaces | ShouldBroadcastNow, ShouldRescue |
| Channel              | earthquakes                      |
| Channel type         | Public                           |
| Broadcast name       | earthquakes.synced               |
| Echo listener        | .earthquakes.synced              |
| Payload              | processed                        |

The event uses `ShouldBroadcastNow`, so broadcasting is performed immediately rather than being dispatched as a queued broadcast job.

The `ShouldRescue` interface allows broadcasting failures to be handled without turning them into synchronization failures.

The event acts as a notification that clients should refresh their data.

It does not transmit the complete earthquake dataset. Its payload contains only the number of processed records.

```mermaid
sequenceDiagram
    participant E as Laravel Event
    participant R as Reverb
    participant J as Laravel Echo
    participant A as REST API
    participant L as Livewire
    participant D as PostgreSQL

    E->>R: earthquakes.synced
    R-->>J: WebSocket notification
    par Visualization refresh
        J->>A: Fetch map and statistics
        A->>D: Query stored data
        D-->>A: Query results
        A-->>J: JSON response
    and Table refresh
        J->>L: Dispatch earthquakes-synced
        L->>D: Execute filtered query
        D-->>L: Paginated records
        L-->>J: Updated component
    end
```

This notification-and-refetch design keeps the event payload small and maintains the database as the source of truth.

If the WebSocket connection becomes unavailable, stored data remains accessible through the dashboard and manual refresh.

Automatic polling is not currently implemented as a fallback.

## 8. Livewire Architecture

The `Dashboard` component manages earthquake table state.

Its public properties represent:

- Location search.
- Minimum magnitude.
- Minimum depth.
- Maximum depth.
- Start date.
- End date.

### Filter Lifecycle

```mermaid
flowchart TD
    A[User changes filter]
    B[Livewire updates property]
    C{Validation passes?}
    D[Reset pagination]
    E[EarthquakeQueryService]
    F[PostgreSQL query]
    G[Render updated table]
    H[Display validation errors]

    A --> B
    B --> C
    C -->|Yes| D
    D --> E
    E --> F
    F --> G
    C -->|No| H
```

Filters are validated before querying the database.

Invalid filter combinations do not produce unrestricted query results.

Changing a filter resets pagination to the first page.

Synchronization events refresh the component while preserving active filters and the current page.

### Shared Query Logic

`EarthquakeQueryService` is used by both the HTTP controller and the Livewire component.

This avoids duplicating ordering and pagination logic.

The REST API currently returns 20 records per page, while the Livewire table returns 15.

Advanced filters are currently exposed through Livewire rather than the public REST API.

The query service orders records by occurrence time in descending order, using the internal database ID as a secondary ordering criterion.

Location searches use PostgreSQL's case-insensitive `ILIKE` operator.

## 9. Statistical Architecture

`EarthquakeStatisticsService` performs statistical calculations using stored earthquake records.

The service calculates:

- Total earthquake counts.
- Counts of earthquakes with magnitude 4.0 or greater.
- Maximum magnitude.
- Average magnitude.
- Hourly activity.
- Magnitude distributions.
- Depth distributions.

Statistics use rolling 24-hour and 7-day time windows.

The hourly activity chart groups records by hour over the previous 24 hours.

Magnitude and depth distributions use the previous seven days.

Magnitude categories are:

| Magnitude range | Category  |
| --------------- | --------- |
| Below 2.0       | Below 2.0 |
| 2.0–2.9         | 2.0–2.9   |
| 3.0–3.9         | 3.0–3.9   |
| 4.0–4.9         | 4.0–4.9   |
| 5.0 and above   | 5.0+      |

Depth categories are:

| Depth range (km) | Category |
| ---------------- | -------- |
| 0–10             | 0–10 km  |
| 10–30            | 10–30 km |
| 30–70            | 30–70 km |
| 70 and above     | 70+ km   |

Records with null depth values are excluded from depth distribution calculations.

Database-side aggregation reduces the amount of raw data transferred to PHP.

PostgreSQL-specific capabilities, including `date_trunc`, support time-based aggregation.

The current implementation favors direct database aggregation over additional materialized views or denormalized statistical tables.

## 10. Frontend Visualization

### Leaflet

Leaflet renders the interactive earthquake map.

The map endpoint limits its response to 500 recent records with valid geographic coordinates, bounding the number of markers rendered in the browser.

Coordinates are validated against the accepted latitude and longitude ranges.

Magnitude-based marker colors provide a visual distinction between earthquake records:

- Green for magnitudes below 3.0.
- Yellow for magnitudes from 3.0 to below 5.0.
- Red for magnitudes of 5.0 and above.

The latest earthquake with valid map coordinates is visually highlighted with a pulsing marker.

Map popups display earthquake magnitude, location, depth, occurrence time in UTC and Greece local time (`Europe/Athens`), along with a link to the corresponding USGS event when available.

### Chart.js

Chart.js renders hourly activity, magnitude distribution, and depth distribution charts.

Charts consume aggregated API responses instead of independently calculating statistics from the complete earthquake dataset.

### Refresh Coordination

JavaScript coordinates map, chart, and statistic refreshes.

Livewire independently manages the earthquake table.

Both presentation mechanisms respond to synchronization notifications.

This avoids introducing a second JavaScript implementation of the table's filtering and pagination logic.

The frontend uses Laravel Echo to subscribe to the public `earthquakes` channel and listen for the `earthquakes.synced` event.

## 11. API Design

The public API provides read-only access to stored earthquake information.

| Endpoint                        | Responsibility               |
| ------------------------------- | ---------------------------- |
| GET /api/earthquakes            | Paginated earthquake records |
| GET /api/earthquakes/map        | Bounded geographic dataset   |
| GET /api/earthquakes/statistics | Aggregated statistics        |

All three endpoints use the named earthquake rate limiter.

The configured limit is 30 requests per minute per IP address.

The public API does not require user authentication.

Synchronization is performed through the Artisan command and scheduler rather than an exposed public synchronization endpoint.

The API's map endpoint returns up to 500 recent records with valid, non-null coordinates within the accepted geographic ranges.

The API's paginated earthquake endpoint returns 20 records per page.

## 12. Security

The application uses several mechanisms to reduce unnecessary exposure:

- Read-only public earthquake endpoints.
- Request rate limiting.
- Validated Livewire filters.
- Parameterized Eloquent queries.
- Environment-based application secrets.
- Bounded map responses.
- Escaped Blade output.
- Safe handling of external links in map popups.

Production deployments must disable debug output, use HTTPS, protect infrastructure credentials, and configure secure WebSocket connections.

The public WebSocket channel carries synchronization metadata rather than private application information.

## 13. Testing Strategy

### Unit Testing

Unit tests verify model behavior and data-processing logic.

### Feature Testing

Feature tests verify application behavior across service, database, HTTP, console, and Livewire boundaries.

Coverage includes:

- Data synchronization.
- API contracts.
- Rate limiting.
- Pagination.
- Statistical aggregation.
- Filter validation.
- Livewire event handling.
- Environment isolation.

External HTTP requests are mocked during automated tests.

### Environment Isolation

Tests use a dedicated PostgreSQL database and separate Redis database indexes.

Cache and session storage use in-memory drivers.

Queues execute synchronously, and broadcasting is disabled during automated testing.

Livewire event tests verify component behavior but do not replace browser-level WebSocket integration testing.

## 14. Continuous Integration

GitHub Actions provides automated quality checks for pushes to the main branch and pull requests.

The CI workflow provisions PostgreSQL and Redis service containers, configures PHP and Node.js, installs dependencies, and runs the project's CI command.

The quality assurance toolchain consists of:

- Laravel Pint for code style.
- PHPStan and Larastan for static analysis.
- Pest for automated tests.

## 15. Architectural Decisions

| Decision                  | Rationale                                                        | Trade-off                                        |
| ------------------------- | ---------------------------------------------------------------- | ------------------------------------------------ |
| Modular monolith          | Clear boundaries with simple deployment                          | Shared application runtime                       |
| PostgreSQL                | Relational integrity and efficient aggregation                   | Database-specific query syntax                   |
| Redis                     | Shared cache, scheduling locks, rate limiting, and queue support | Additional infrastructure dependency             |
| Service layer             | Reusable and testable business logic                             | Additional abstraction                           |
| Livewire                  | Server-driven interactive UI                                     | Network requests for component updates           |
| Leaflet                   | Interactive geographic visualization                             | Browser rendering constraints                    |
| Chart.js                  | Dedicated statistical visualization                              | JavaScript lifecycle management                  |
| Reverb                    | Event-driven dashboard updates                                   | Persistent WebSocket infrastructure              |
| Upsert synchronization    | Prevent duplicate external identifiers                           | Stable external identifiers are required         |
| Bounded map responses     | Predictable frontend workload                                    | Not all stored earthquakes appear simultaneously |
| Database-side aggregation | Reduced application memory usage                                 | Aggregation cost grows with dataset size         |

## 16. Known Limitations and Future Improvements

The current architecture has several deliberate limitations:

- Advanced filters are not yet exposed through the public REST API.
- Automatic refresh depends on WebSocket availability.
- Historical backfill is not part of the current synchronization workflow.
- Map visualization is limited to 500 recent records.
- PostgreSQL-specific queries reduce database portability.
- Statistical queries may require additional optimization as the dataset grows.
- Production deployment requires reliable scheduler and WebSocket infrastructure.

Potential future improvements include:

- Polling fallback during WebSocket outages.
- Historical earthquake backfill.
- Public API filtering and formal API resources.
- Marker clustering.
- Query performance profiling.
- Cached statistical aggregates.
- Browser-level end-to-end testing.
- Production monitoring and health checks.

These improvements are not required to demonstrate the current application's core architectural capabilities.

## 17. Conclusion

LiveQuake demonstrates how a Laravel application can combine external data ingestion, relational persistence, reusable services, reactive interfaces, REST APIs, and event-driven communication within a maintainable modular monolith.

The architecture prioritizes clarity, testability, and practical implementation over unnecessary distributed-system complexity.