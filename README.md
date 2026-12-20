# LiveQuake

Real-time global earthquake monitoring dashboard built with Laravel, Livewire, and the USGS Earthquake Hazards API.

LiveQuake collects, stores, and visualizes global seismic activity through an interactive dashboard, combining automated data synchronization, geospatial visualization, statistical analysis, and WebSocket-driven updates.

## Features

- Automated earthquake synchronization from USGS.
- Interactive global earthquake map.
- Real-time dashboard updates through WebSockets.
- Earthquake statistics for the last 24 hours and 7 days.
- Hourly earthquake activity chart.
- Magnitude and depth distribution charts.
- Searchable and paginated earthquake records.
- Filtering by location, magnitude, depth, and date range.
- UTC and Greece local time display.
- Public, rate-limited REST API.
- Automated testing, static analysis, and continuous integration.

## Technology Stack

| Technology         | Purpose                               |
| ------------------ | ------------------------------------- |
| PHP 8.5            | Backend programming language         |
| Laravel 13         | Application framework                |
| Livewire 4         | Reactive UI and earthquake filtering |
| Flux UI            | UI components                        |
| PostgreSQL         | Persistent earthquake storage        |
| Redis              | Caching, rate limiting, and scheduler locks |
| Laravel Reverb     | WebSocket server                     |
| Laravel Echo       | Client-side event subscription       |
| Leaflet            | Interactive geographic visualization |
| Chart.js           | Statistical charts                   |
| Tailwind CSS       | Application styling                  |
| Vite               | Frontend asset bundling              |
| Pest               | Automated testing                    |
| Larastan / PHPStan | Static analysis                      |
| Laravel Pint       | Code formatting                      |
| GitHub Actions     | Continuous integration               |

## Architecture Overview

LiveQuake follows a layered Laravel architecture that separates data ingestion, business logic, persistence, HTTP endpoints, and presentation.

```mermaid
flowchart TD
    USGS[USGS Earthquake API]
    Scheduler[Laravel Scheduler]
    Command[SyncEarthquakes Command]
    Service[EarthquakeService]
    DB[(PostgreSQL)]
    Event[EarthquakesSynced Event]
    Reverb[Laravel Reverb]
    Echo[Laravel Echo]
    API[REST API]
    Livewire[Livewire Dashboard]
    Query[EarthquakeQueryService]
    Stats[EarthquakeStatisticsService]
    UI[Map, Charts and Statistics]

    Scheduler --> Command
    Command --> Service
    Service --> USGS
    Service --> DB
    Service --> Event
    Event --> Reverb
    Reverb --> Echo
    Echo --> UI
    Echo --> Livewire
    UI --> API
    API --> Query
    API --> Stats
    API --> DB
    Livewire --> Query
    Query --> DB
    Stats --> DB
```

For a detailed explanation of architectural decisions, see [ARCHITECTURE.md](ARCHITECTURE.md).

## Getting Started

### Docker (Recommended)

Docker provides a complete, self-contained application environment.

#### Prerequisites

- Docker Engine or Docker Desktop.
- Docker Compose v2 or later.
- Internet access for image builds and USGS synchronization.

No local PHP, Composer, Node.js, PostgreSQL, or Redis installation is required.

#### Quick Start

Clone the repository, navigate to the project directory, and run:

```bash
docker compose up -d --build
```

Open the dashboard at:

http://localhost:8080

The first startup automatically:

- Builds the application and frontend assets.
- Starts PostgreSQL and Redis.
- Generates application and Reverb secrets.
- Runs database migrations.
- Starts PHP-FPM, Nginx, Reverb, and the Laravel scheduler.

Earthquake data is populated automatically by the scheduler.

#### Docker Services

| Service   | Responsibility                          |
| --------- | --------------------------------------- |
| nginx     | HTTP server and WebSocket reverse proxy |
| app       | Laravel application using PHP 8.5-FPM   |
| postgres  | PostgreSQL 17 database                  |
| redis     | Redis 7 cache and scheduling locks      |
| reverb    | Real-time WebSocket server              |
| scheduler | Automated earthquake synchronization    |
| init      | One-time initialization and migrations  |

The initialization service exits successfully after completing its tasks.

A separate queue worker is not required because earthquake synchronization runs through the scheduler and broadcasting is synchronous.

#### Common Commands

Check service status:

```bash
docker compose ps -a
```

View application logs:

```bash
docker compose logs -f
```

Manually synchronize earthquake data:

```bash
docker compose exec app sh /var/www/html/docker/entrypoint.sh php artisan earthquakes:sync
```

Stop the application:

```bash
docker compose down
```

Start the existing environment:

```bash
docker compose up -d
```

Rebuild after source code changes:

```bash
docker compose up -d --build
```

#### Persistent Storage

Docker named volumes preserve:

- PostgreSQL database records.
- Redis data.
- Laravel storage and generated application secrets.

Stopping or removing containers with `docker compose down` preserves these volumes.

**Warning:** Running `docker compose down -v` removes the persistent volumes and their stored data.

The default Docker configuration is intended for local use and binds the HTTP server to `127.0.0.1:8080`.

### Manual Installation (Alternative)

#### Prerequisites

- PHP 8.5
- Composer 2
- Node.js 22 and npm
- PostgreSQL
- Redis
- PHP PostgreSQL extensions

PostgreSQL and Redis must be running before starting the application.

#### Installation

Clone the repository and navigate to the project directory.

Install PHP dependencies:

```bash
composer install
```

Create the environment configuration:

```bash
cp .env.example .env
```

On Windows PowerShell:

```powershell
Copy-Item .env.example .env
```

Generate the application key:

```bash
php artisan key:generate
```

#### Environment Configuration

Configure the PostgreSQL connection in `.env`:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=livequake
DB_USERNAME=your_username
DB_PASSWORD=your_password
```

Create the database before running migrations.

Configure Redis:

```dotenv
REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_DB=0
REDIS_CACHE_DB=1

CACHE_STORE=redis
QUEUE_CONNECTION=redis
```

Configure Laravel Reverb using matching application credentials:

```dotenv
BROADCAST_CONNECTION=reverb

REVERB_APP_ID=your_app_id
REVERB_APP_KEY=your_app_key
REVERB_APP_SECRET=your_app_secret

REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080

REVERB_HOST=localhost
REVERB_PORT=8080
REVERB_SCHEME=http

VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
```

Never commit the `.env` file or application secrets.

#### Database and Frontend Setup

Run database migrations:

```bash
php artisan migrate
```

Install frontend dependencies:

```bash
npm ci
```

Build frontend assets:

```bash
npm run build
```

#### Running the Application

Start the following processes in separate terminals.

Application server:

```bash
php artisan serve
```

WebSocket server:

```bash
php artisan reverb:start
```

Task scheduler:

```bash
php artisan schedule:work
```

For frontend development, optionally start the asset development server:

```bash
npm run dev
```

Open the dashboard at:

http://localhost:8000

## Earthquake Synchronization

LiveQuake retrieves earthquake data from the USGS Earthquake Hazards Program and stores it in PostgreSQL.

To manually synchronize earthquake data:

```bash
php artisan earthquakes:sync
```

The synchronization command fetches 100 earthquakes by default. The requested limit can be customized, up to a maximum of 1,000 records:

```bash
php artisan earthquakes:sync --limit=500
```

The synchronization process:

- Retrieves GeoJSON data from the USGS API.
- Uses a 20-second HTTP timeout and up to 3 retry attempts with a 500 ms delay.
- Validates and transforms incoming earthquake records.
- Skips incomplete records.
- Processes records in database batches of up to 500.
- Uses the unique USGS event identifier to update existing records without creating duplicates.

Database changes are committed within a transaction. After a successful transaction, a broadcast event notifies connected dashboard clients when records have been processed.

The Laravel scheduler executes the synchronization command every minute. Scheduled executions use a five-minute overlap-prevention lock.

The dashboard refresh button reloads stored earthquake data. It does not initiate a new request to USGS.

## Dashboard

### Global Earthquake Map

The interactive Leaflet map displays up to 500 recent earthquake records with valid geographic coordinates.

Markers are categorized by magnitude:

| Magnitude        | Marker color |
| ---------------- | ------------ |
| Below 3.0        | Green        |
| 3.0 to below 5.0 | Yellow       |
| 5.0 and above    | Red          |

The latest earthquake is visually highlighted with a pulsing marker.

Map popups display earthquake magnitude, location, depth, occurrence time in UTC and Greece local time (Europe/Athens), along with a link to the corresponding USGS event when available.

### Statistics

The dashboard displays:

- Total earthquakes during the last 24 hours.
- Earthquakes with magnitude 4.0 or greater.
- Maximum recorded magnitude.
- Average magnitude.
- Hourly seismic activity.
- Magnitude distribution.
- Depth distribution.

### Earthquake Records

The Livewire-powered table supports:

- Case-insensitive location search.
- Minimum magnitude.
- Minimum and maximum depth.
- Start and end dates.
- Combined filters.
- Pagination.
- Filter reset.
- Automatic refresh following synchronization events.

Earthquake occurrence times are displayed in both UTC and Greece local time (Europe/Athens). Date filters use UTC.

## REST API

All earthquake endpoints are publicly accessible and protected by rate-limiting middleware.

The base URL depends on the installation method:

| Installation | Base URL |
| ------------- | -------- |
| Docker | `http://localhost:8080/api` |
| Manual | `http://localhost:8000/api` |

| Method | Endpoint                | Description                                      |
| ------ | ----------------------- | ------------------------------------------------ |
| GET    | /earthquakes            | Paginated earthquake records                     |
| GET    | /earthquakes/map        | Recent earthquake records for map visualization |
| GET    | /earthquakes/statistics | Aggregated earthquake statistics                |

### Earthquake Records

```http
GET /api/earthquakes?page=1
```

Returns earthquake records ordered from newest to oldest, with 20 records per page.

Advanced search and filtering are currently provided through the Livewire dashboard.

### Map Data

```http
GET /api/earthquakes/map
```

Returns up to 500 recent earthquake records with valid geographic coordinates.

### Statistics

```http
GET /api/earthquakes/statistics
```

Returns aggregated statistics for the last 24 hours and 7 days, including hourly activity and magnitude and depth distributions.

### Rate Limiting

The earthquake API uses the named `earthquakes` rate limiter, with a limit of 30 requests per minute per client IP.

Requests exceeding the configured limit receive an HTTP 429 response.

The public REST API is read-only. Earthquake synchronization is performed through the Artisan command and Laravel scheduler.

## Project Structure

```text
Dockerfile
compose.yaml
.dockerignore
docker/
├── entrypoint.sh
├── init.sh
└── nginx/
    └── default.conf

app/
├── Console/
│   └── Commands/
│       └── SyncEarthquakes.php
├── Events/
│   └── EarthquakesSynced.php
├── Http/
│   └── Controllers/
│       └── EarthquakeController.php
├── Livewire/
│   └── Dashboard.php
├── Models/
│   └── Earthquake.php
├── Providers/
│   └── AppServiceProvider.php
└── Services/
    ├── EarthquakeService.php
    ├── EarthquakeQueryService.php
    └── EarthquakeStatisticsService.php

database/
├── factories/
└── migrations/

resources/
├── css/
│   ├── app.css
│   └── earthquake-dashboard.css
├── js/
│   ├── app.js
│   ├── echo.js
│   └── earthquake-dashboard.js
└── views/

routes/
├── api.php
├── console.php
└── web.php

tests/
├── Feature/
└── Unit/
```

## Testing

LiveQuake uses Pest for automated unit and feature testing.

The test suite covers:

- Earthquake model behavior.
- USGS data processing.
- Database synchronization.
- Artisan synchronization commands.
- API responses and pagination.
- API rate limiting.
- Statistical calculations.
- Livewire filtering and validation.
- Livewire pagination and event handling.
- Testing environment isolation.

### Testing Environment

Tests use a dedicated PostgreSQL database:

```text
livequake_testing
```

Redis testing databases are isolated from the application:

| Purpose             | Redis database |
| ------------------- | -------------- |
| Default application | 0              |
| Application cache   | 1              |
| Testing             | 2              |
| Testing cache       | 3              |

Tests use in-memory caching and sessions, synchronous queues, and disabled broadcasting.

Create the dedicated testing database before running the test suite.

Run all tests:

```bash
php artisan test
```

Run the Livewire dashboard tests:

```bash
php artisan test tests/Feature/Livewire/DashboardTest.php
```

## Code Quality

Format PHP source code:

```bash
vendor/bin/pint
```

Run static analysis:

```bash
composer types:check
```

Run the complete CI checks:

```bash
composer ci:check
```

## Continuous Integration

GitHub Actions runs automated checks on pushes to the main branch and pull requests.

The CI environment includes:

- PHP 8.5
- Node.js 22
- PostgreSQL 17
- Redis 7
- Composer 2

The workflow installs application dependencies and executes the project's CI checks.

## Production Considerations

A production deployment requires:

- A persistent PostgreSQL database.
- A Redis instance.
- HTTPS configuration.
- Secure environment variables.
- A continuously available WebSocket server.
- A configured Laravel scheduler.
- Production frontend assets.
- Disabled application debugging.

The dashboard reads stored earthquake data independently of the USGS API. However, automatic updates depend on the synchronization scheduler and WebSocket infrastructure being available.

LiveQuake is an informational monitoring dashboard, not an official earthquake early-warning system.

## Data Sources and Attribution

Earthquake data is provided by the [USGS Earthquake Hazards Program](https://earthquake.usgs.gov/earthquakes/feed/).

Map visualization is powered by [Leaflet](https://leafletjs.com/) and uses map tiles from [OpenStreetMap](https://www.openstreetmap.org/).

Map data © OpenStreetMap contributors.
