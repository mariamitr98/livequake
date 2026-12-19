# LiveQuake

> **Real-time global earthquake monitoring dashboard** — Laravel 13 · Livewire 4 · Leaflet · PostgreSQL · USGS Earthquake Hazards API

LiveQuake είναι μια δημόσια διαθέσιμη web εφαρμογή παρακολούθησης σεισμών σε πραγματικό χρόνο.
Αντλεί **πραγματικά δεδομένα** από το USGS Earthquake Hazards API, τα αποθηκεύει σε PostgreSQL
και τα παρουσιάζει μέσα από διαδραστικό παγκόσμιο χάρτη, ιστορικό σεισμών και σελίδα στατιστικών.

Το project υπάρχει για **δύο λόγους**: (α) να είναι ένα πραγματικό, χρηστικό εργαλείο, και
(β) να αποτελεί ένα portfolio project στο οποίο κάθε αρχιτεκτονική απόφαση είναι
**κατανοητή, τεκμηριωμένη και ικανή να εξηγηθεί σε συνέντευξη**.

---

## 1. Scope

### Σε scope
- Πραγματικά δεδομένα σεισμών (USGS)
- Αυτόματος, περιοδικός συγχρονισμός
- Διαδραστικός παγκόσμιος χάρτης (Leaflet + OSM/CARTO)
- Ιστορικό σεισμών με αναζήτηση, φίλτρα, sorting, pagination
- Στατιστικά (μέγεθος, βάθος, χρόνος, περιοχές)
- Ενημέρωση UI **χωρίς** πλήρες page reload (Livewire + Echo/Reverb)
- Δημόσιο REST API
- Responsive σχεδιασμός
- Αυτοματοποιημένα tests (Pest)
- Public deployment

### Εκτός scope (ρητές αποφάσεις, όχι παραλείψεις)
| Δεν θα υπάρχει | Γιατί |
|---|---|
| Authentication / Login / Register | Δεν χρειάζεται — η εφαρμογή είναι δημόσια, read-only παρατηρητής. Η αφαίρεση ολοκληρωμένων αρχείων είναι **μέρος του architecture exercise**. |
| Χρήστης & ρόλοι | Δεν προκύπτουν από καμία λειτουργία του προϊόντος. |
| Admin panel / Filament | Θα πρόσθετε επιφάνεια χωρίς λειτουργική αξία για ένα public monitor. |
| Demo mode / ψεύτικα δεδομένα | Το project υπάρχει επειδή χρησιμοποιεί **αληθινά** δεδομένα. Ψεύτικα δεδομένα θα ακύρωναν την αξία του. |
| Microservices | Μονόλιθος. Καμένας ορθολογικός λόγος για 3 υπηρεσίες σε ένα project αυτού του μεγέθους. |
| Redis | Δεν χρειάζεται: file/database cache, database queue, `ShouldBroadcastNow` για τα broadcast events. |

---

## 2. Τεχνολογίες & γιατί

| Τεχνολογία | Έκδοση | Χρήση | Γιατί αυτή |
|---|---|---|---|
| PHP | 8.5.9 | Backend | |
| Laravel | 13.48.0 | Framework | Το πλήρες stack (scheduler, HTTP client, queues, events, broadcasting) σε ένα framework, με τα conventions που ζητούν σε συνέντευξη. |
| Livewire | 4.4.13 | Διαδραστικά components | Server-driven UI χωρίς SPA. Κρατά τη λογική στο PHP (όχι JS) και ταιριάζει με το «μικρό» bundle. |
| Blade + Flux | 2.22.0 (free) | Templates + UI kit | Blade components χωρίς inline markup. Το Flux free έχει sidebar/navbar/card/table/icon — αρκετά, χωρίς Pro licence. |
| Tailwind CSS | 4.x | Styling | Utility-first, με semantic design tokens (βλ. §4). |
| Vite | 8.x (vite-plus) | Build | |
| PostgreSQL | 16+ (Supabase) | Βάση δεδομένα | `timestamptz`, `pg_trgm` (για το location search), JSONB, υψηλή concurrency. |
| Supabase | Free tier | DB hosting | Managed Postgres με SSL, backups και REST. Δεν μπλοκάρει το Render free tier (το δικό του Postgres λήγει). |
| USGS Earthquake API | v1 | Πηγή δεδομένων | Δημόσιο, δωρεάν, επίσημο, GeoJSON. Είναι η *αυθεντική* πηγή — όχι mock. |
| Laravel Reverb | latest | WebSocket server | Self-hosted, χωρίς vendor lock-in, χωρίς κόστος. |
| Laravel Echo + Pusher client | latest | WS client | Standard de-facto pairing με Reverb. |
| Leaflet.js | 1.9 | Χάρτης | Ελαφύ, χωρίς API key, με ώριμα plugins (clustering). |
| CARTO / OSM | — | Basemap | Dark basemap (CARTO `dark_matter`) χωρίς API key, με attribution. |
| Pest | 5.4 | Testing | PHPUnit-compatible, readable, με `pest-plugin-laravel`. |
| Larastan | 3.9 | Static analysis | Level 7 στο CI. Ήδη εγκατεστημένο. |
| Pint | 1.27 | Code style | Ήδη εγκατεστημένο, τρέχει στο CI. |
| Docker + Render | — | Deployment | Containerized, με managed Postgres. |

---

## 3. Αρχιτεκτονική

```
┌──────────────────────┐
│   USGS Earthquake API │   GeoJSON
└──────────┬───────────┘
           │  HTTP (Http::retry, timeout, User-Agent)
           ▼
┌──────────────────────────────────────────────┐
│  Laravel Scheduler  →  earthquakes:sync       │  κάθε 5 λεπτά
└──────────┬───────────────────────────────────┘
           ▼
┌──────────────────────────────────────────────┐
│  EarthquakeSyncService                        │
│   1. UsgsApiService  → fetch + validate      │
│   2. transform       → GeoJSON → DTO         │
│   3. upsert          → insert / update       │  unique(usgs_id)
│   4. rollups         → ενημέρωση aggregates   │
└──────────┬───────────────────────────────────┘
           ▼
┌──────────────────────┐        ┌──────────────────────┐
│  PostgreSQL          │◄───────┤  Read side            │
│  · earthquakes       │        │  · Livewire components│
│  · daily_rollups     │        │  · API Controllers    │
└──────────┬───────────┘        └──────────┬───────────┘
           │                               │
           ▼                               ▼
   ┌───────────────┐            ┌──────────────────────┐
   │ Broadcast     │            │  Leaflet (fetch API) │
   │ Events        │───────────▶│  Echo → Reverb → JS  │
   └───────────────┘            └──────────────────────┘
                                        + wire:poll fallback
```

### Write path (ingestion)
1. `php artisan earthquakes:sync` τρέχει από τον Scheduler (ή από το CI cron στο production).
2. `UsgsApiService` καλεί το USGS με `Http::retry()`, timeout και identifying `User-Agent`.
3. Το GeoJSON μετατρέπεται σε typed arrays (`EarthquakeData` DTO).
4. `EarthquakeSyncService` κάνει **upsert** βασισμένο στο `usgs_id` (unique index) → **μηδενικά duplicates**, και ενημερώνει τα rollups.
5. Μετά την αποθήκευση εκπέμπεται **ένα aggregate event ανά batch** (όχι ένα ανά σεισμό) + ένα event για *significant* σεισμούς.

### Read path (UI + API)
- Τα **φίλτρα** ζουν στο Livewire (UI state).
- Τα **δεδομένα του χάρτη** τραβιούνται από JS μέσω του REST API — **δεν** περνούν ποτέ από το Livewire payload (performance).
- Τα **στατιστικά** διαβάζουν pre-aggregated rollups, όχι `GROUP BY` σε εκατομμύρια rows.

---

## 4. Design system

**Dark-only.** Μία παλέτα, χωρίς toggle — όπως τα monitoring dashboards (Grafana, Datadog). Το Flux
default σε `system` θα ακολουθούσε το OS preference και θα έσπαγε το design, οπότε το dark
επιβάλλεται ρητά στο `partials/head.blade.php`.

| Token | Hex | Χρήση |
|---|---|---|
| `surface` | `#0B1220` | Background |
| `card` | `#151F30` | Cards, panels |
| `primary` | `#2DD4BF` | Accent, live indicator, primary actions |
| `moderate` | `#F59E0B` | Magnitude 4.0–5.9 |
| `strong` | `#EF4444` | Magnitude 6.0+ |
| `muted` | `#94A3B8` | Secondary text |

Οι τιμές ορίζονται **μία φορά** στο Tailwind `@theme` ως CSS variables. Τα Blade templates
χρησιμοποιούν semantic classes (`bg-surface`, `text-muted`) και **δεν** γράφουν
ποτέ `dark:` prefixes — έτσι υπάρχει ένα single source of truth για το theme.

---

## 5. Data model

### `earthquakes`
| Στήλη | Τύπος | Σημειώσεις |
|---|---|---|
| `id` | bigint PK | |
| `usgs_id` | varchar **UNIQUE** | Idempotency key του upsert |
| `magnitude` | decimal(4,1) nullable | Partial index (NULLs δεν μπαίνουν στο index) |
| `magnitude_type` | varchar nullable | `mw`, `mb`, `ml`… — χωρίς αυτό τα magnitudes δεν είναι συγκρίσιμα |
| `place` | varchar **nullable** | Το USGS δίνει null για σεισμούς στη θάλασσα |
| `region` | varchar nullable | Denormalized: το `place` πριν το κόμμα |
| `country` | varchar nullable | Denormalized: το `place` μετά το κόμμα |
| `latitude` | decimal(10,7) | |
| `longitude` | decimal(10,7) | |
| `depth` | decimal(6,2) nullable | km |
| `occurred_at` | **timestamptz** | UTC πάντα |
| `usgs_updated_at` | timestamptz nullable | Change detection (delta sync) |
| `type` | varchar nullable | `earthquake`, `quarry blast`, `ice quake`… → φίλτρο «μόνο σεισμοί» |
| `alert` | varchar nullable | PAGER: `green/yellow/orange/red` → ορισμός «significant» |
| `significance` | integer nullable | Επίσημο USGS score (0–1000) |
| `felt` | integer nullable | Πόσοι το ένιωσαν |
| `tsunami` | boolean | |
| `url` | text nullable | |
| `synced_at` | timestamptz nullable | |
| `created_at` / `updated_at` | timestamps | |

**Indexes:** `unique(usgs_id)` · `occurred_at` · `(occurred_at, magnitude)` · `magnitude`
(partial) · `depth` · GIN trigram στο `place` (για το ILIKE search με `pg_trgm`).

### `earthquake_daily_rollups`
`(date, magnitude_bucket, count, max_magnitude, avg_depth, region, country)` — read model
για τη σελίδα Statistics. Ενημερώνεται **incremental μέσα στο sync**, όχι per-request.

---

## 6. REST API

| Method | Endpoint | Λειτουργία |
|---|---|---|
| GET | `/api/earthquakes` | Λίστα με φίλτρα, sorting, pagination |
| GET | `/api/earthquakes/latest` | Πρόσφατοι σεισμοί (για τον χάρτη) |
| GET | `/api/earthquakes/statistics` | Aggregates για τη σελίδα στατιστικών |
| GET | `/api/earthquakes/{usgs_id}` | Συγκεκριμένος σεισμός |

Παράμετροι: `min_magnitude` · `max_magnitude` · `min_depth` · `max_depth` · `from` · `to`
· `search` · `bbox` · `sort` · `per_page` (hard cap) · `page`.

Θα υλοποιηθεί με **API Resources**, **FormRequests** (validation), **throttle** rate limiting,
CORS config, και **OpenAPI docs** (Scramble) στο `/api/docs`.

---

## 7. Testing

### Απομόνωση του test environment

Το suite τρέχει στις **ίδιες μηχανές με την production** (PostgreSQL + Redis), αλλά σε
απομονωμένες βάσεις — έτσι τα tests ελέγχουν την πραγματική συμπεριφορά του engine
(timestamptz, decimals, upsert) χωρίς να αγγίζουν τα δεδομένα development.

| Υπηρεσία | Development | Testing |
|---|---|---|
| PostgreSQL | `livequake` | `livequake_testing` |
| Redis (throttle counters) | DB 0 | DB 2 |
| Redis (cache) | DB 1 | DB 3 |
| Cache | Redis | `array` |
| Queue | Redis | `sync` |
| Session | database | `array` |
| USGS API | πραγματικό | `Http::fake()` + `preventStrayRequests()` |

Το όνομα της βάσης είναι **pinned** στο `phpunit.xml`, ώστε ένα missing `.env.testing`
να μην μπορεί ποτέ να δείξει τα tests στα development δεδομένα. Το `RefreshDatabase`
κάνει truncate σε κάθε πίνακα, οπότε το isolation είναι θέμα ασφάλειας, όχι ευκολίας.

### Τι καλύπτεται

| Περιοχή | Τι ελέγχεται |
|---|---|
| **GeoJSON mapper** (unit) | Μετατροπή USGS → attributes, ms-epoch → UTC, σειρά συντεταγμένων, defaults, απόρριψη malformed features |
| **Model** (unit) | Casts, mass-assignment προστασία |
| **Service** (feature) | Upsert χωρίς duplicates, batching, transaction rollback σε αποτυχία μετά το πρώτο batch, retry μετά από transient failure, διατήρηση δεδομένων σε API failure |
| **REST API** (feature) | Pagination, ordering, JSON contract, rate limiting (429), per-client counters, recovery μετά το window |
| **Command** (feature) | Exit codes, validation του limit, scheduler configuration, overlap protection |

### Εκτέλεση

```bash
composer test        # pint + phpstan + pest
php artisan test     # μόνο pest
```

---

## 8. Φάσεις ανάπτυξης

### ✅ Φάση 0 — Βάση & καθαρισμός (ολοκληρωμένη)
- [x] PHP 8.5.9, Composer, Node 22.16, Git 2.56.1
- [x] Laravel 13.48.0 + Livewire starter kit
- [x] Pest + Larastan + Pint
- [x] `pdo_sqlite` ενεργοποιημένο (μπλόκαρε τα migrations & τα tests)
- [x] `memory_limit` 128M → 1G (το PHPStan έριχνε crash με 128M)
- [x] **Πλήρης αφαίρεση authentication** (2 packages, 12 app files, 22 views, 8 tests, 4 migrations, 2 configs)
- [x] `APP_NAME=LiveQuake`, `SESSION_DRIVER=file`
- [x] Dark-only theme, οριζόντιο navigation
- [x] `git init` με καθαρό baseline commit

### ⬜ Φάση 1 — Database & Model
- [ ] Supabase project + connection string
- [ ] `config/database.php`: pgsql, `timezone => 'UTC'`, `pg_trgm` extension
- [ ] Migration `earthquakes` (με το schema της §5)
- [ ] Migration `earthquake_daily_rollups`
- [ ] Model `Earthquake`: casts, scopes (`scopeSignificant`, `scopeInDateRange`, `scopeMagnitudeAtLeast`), accessors (`magnitudeColor`, `region`)
- [ ] Factory με deterministic data (μόνο για tests)

### ⬜ Φάση 2 — USGS Integration
- [ ] Μελέτη των GeoJSON endpoints (`all_hour`, `all_day`, `all_week`, `all_month`, `count.php`)
- [ ] `UsgsApiService`: `Http::retry()`, timeout, `User-Agent`, typed DTO output
- [ ] `EarthquakeTransformer`: GeoJSON → `EarthquakeData` (ms epoch → UTC, `place` → region/country)
- [ ] `EarthquakeSyncService`: upsert με `usgs_id`, χωρίς duplicates, transaction, error handling
- [ ] `EarthquakeRollupService`: ενημέρωση daily rollups
- [ ] `php artisan earthquakes:sync` (options: `--since`, `--backfill`, `--dry-run`)
- [ ] Scheduler registration
- [ ] Logging + retry σε transient failures (429/5xx)

### ⬜ Φάση 3 — REST API
- [ ] `routes/api.php`
- [ ] `EarthquakeController` + `EarthquakeResource` (index/latest/show/statistics)
- [ ] `EarthquakeFilterRequest` (validation των query params)
- [ ] Φίλτρα, sorting, pagination (cursor για μεγάλα sets)
- [ ] Rate limiting + CORS + API docs

### ⬜ Φάση 4 — Frontend
- [ ] Design tokens στο Tailwind `@theme` (§4)
- [ ] Navigation (Overview / Live Map / Earthquakes / Statistics) + responsive mobile nav
- [ ] **Dashboard** `/` — KPIs (24h count, strongest, avg depth, significant), mini map, latest list, last-sync
- [ ] **Live Map** `/map` — Leaflet, dark basemap, markers ανά μέγεθος, popups, clustering, φίλτρα, auto-refresh
- [ ] **History** `/earthquakes` — search, φίλτρα, sorting, pagination, detail drawer
- [ ] **Statistics** `/statistics` — charts (over time, magnitude, depth, top regions)
- [ ] Responsive + empty/loading/error states

### ⬜ Φάση 5 — Real-time
- [ ] `laravel/reverb` + `laravel/echo` + `pusher-js`
- [ ] Events: `EarthquakesSynced` (batch), `SignificantEarthquakeDetected`
- [ ] `ShouldBroadcastNow` (χωρίς Redis, χωρίς queue worker)
- [ ] Livewire components ενημερώνονται μέσω Echo
- [ ] **Graceful degradation**: αν το WS πέσει → fallback σε `wire:poll`

### 🟡 Φάση 6 — Testing
- [x] Unit: GeoJSON transformation, ms-epoch dates, defaults, malformed features
- [x] Unit: model casts & mass-assignment προστασία
- [x] Feature: HTTP fake του USGS, upsert, no-duplicates, batching, transaction rollback
- [x] Feature: retry σε transient failure, διατήρηση δεδομένων σε API failure
- [x] Feature: REST endpoint — pagination, ordering, JSON contract, rate limiting (429)
- [x] Feature: artisan command — exit codes, limit validation, scheduler config, overlap protection
- [x] Fixtures: καταγεγραμμένα USGS payloads ως αρχεία JSON
- [x] Test isolation: PostgreSQL `livequake_testing` + απομονωμένα Redis DBs
- [x] CI: Postgres & Redis service containers στο GitHub Actions
- [ ] Livewire: component rendering, filter updates
- [ ] Events: `Event::fake()` assertions
- [ ] Coverage report στο CI

### ⬜ Φάση 7 — Deployment & docs
- [ ] GitHub repo + README (architecture, decisions, screenshots)
- [ ] `Dockerfile` (multi-stage: node build → php-fpm) + `docker-compose` (app, postgres, reverb)
- [ ] `render.yaml` blueprint
- [ ] GitHub Actions: CI (tests + pint + phpstan) **και** cron για το sync
- [ ] Production scheduler, migrations, `APP_DEBUG=false`, `config:cache`
- [ ] Domain + monitoring

---

## 9. Εκτίμηση χρόνου

Υπόθεση: **μόνος developer, ~4-6 ώρες αποτελεσματικής δουλειάς την ημέρα.**

| Φάση | Εργασία | Ώρες |
|---|---|---|
| 0 | Βάση & καθαρισμός auth | ✅ ολοκληρώθηκε (~4h) |
| 1 | Database & Model | 3 – 4 |
| 2 | USGS Integration | 6 – 8 |
| 3 | REST API | 4 – 5 |
| 4 | Frontend (4 σελίδες + Leaflet) | 12 – 16 |
| 5 | Real-time (Reverb/Echo + fallback) | 4 – 6 |
| 6 | Testing | 6 – 8 |
| 7 | Deployment & docs | 5 – 7 |
| | **Σύνολο υπολειπόμενου** | **40 – 54 ώρες** |

### Χρονικός χάρτης (προτεινόμενος ρυθμός)
| Περίοδος | Στόχος |
|---|---|
| Εβδομάδα 1 | Φάση 1 + 2 → **τα δεδομένα έρχονται από το USGS και μπαίνουν στη βάση** |
| Εβδομάδα 2 | Φάση 3 → **το API δουλεύει και τεκμηριώνεται** |
| Εβδομάδα 3–4 | Φάση 4 → **οι 4 σελίδες ολοκληρώνονται** |
| Εβδομάδα 5 | Φάση 5 + 6 → real-time & tests |
| Εβδομάδα 6 | Φάση 7 → **deploy + README** |

**Σύνολο: ~6 εβδομάδες** (≈40-54 ώρες αποτελεσματικής δουλειάς).
Με buffer για debugging/edge cases: **7 εβδομάδες**.

---

## 10. Γνωστά ρίσκα & πώς τα αντιμετωπίζουμε

| Ρίσκο | Αντιμετώπιση |
|---|---|
| **Render free κοιμάται** μετά από ~15 λεπτά αδράνειας → χάνονται WS και cron | **Polling-first**: το `wire:poll` είναι ο primary μηχανισμός, τα websockets είναι *enhancement* με fallback. Το τεκμηριώνεται στο README ως συνειδητή απόφαση. |
| **Render free δεν έχει cron** | GitHub Actions cron → προστατευμένο endpoint `POST /api/internal/sync` (shared secret). Εναλλακτικά: Supabase `pg_cron` + `pg_net`. |
| **Το free Postgres του Render λήγει** | Supabase (πλήρες managed, free tier). |
| **USGS rate limits** | Sync κάθε 5 λεπτά (όχι κάθε λεπτά), identifying `User-Agent`, `Http::retry()` με backoff, upsert ώστε να μην ξανατραβάμε δεδομένα. |
| **Τα `all_*` feeds είναι rolling windows** | Για ιστορικό: backfill με `count.php?format=geojson&starttime=&endtime=`. |
| **Leaflet με χιλιάδες markers** | `preferCanvas` + `circleMarker` + clustering + server-side cap στο API response. |

---

## 11. Τι μαθαίνουμε (interview talking points)

MVC · Request Lifecycle · Service Container · Dependency Injection · Service Providers ·
Middleware · Eloquent ORM · Migrations · **Database Indexing & Query Optimization** ·
**Denormalization & read models** · RESTful APIs · **API Resources & Contracts** ·
**Request Validation** · HTTP Client & retry · Events & Listeners · WebSockets ·
**Task Scheduling** · **Graceful degradation & fallbacks** · Livewire Lifecycle ·
Automated Testing · **Static analysis (Larastan)** · **Code style (Pint)** ·
Docker · CI/CD · **Observability & structured logging**

---

## 12. Definition of Done

- [ ] Ο χάρτης δείχνει πραγματικούς σεισμούς και ενημερώνεται μόνος του
- [ ] Κάθε filter combination δίνει σωστό αποτέλεσμα στο UI **και** στο API
- [ ] Το API είναι documented και rate-limited
- [ ] `composer test` (pint + phpstan + pest) περνάει στο CI
- [ ] Test coverage ≥ 80% σε `app/Services` και `app/Http`
- [ ] Η εφαρμογή είναι δημόσια, με SSL, χωρίς debug output
- [ ] Το README εξηγεί κάθε αρχιτεκτονική απόφαση με το «γιατί»
- [ ] Καμία έμμεση εξάρτηση από auth, Redis ή microservices

---

*LiveQuake — data από [USGS Earthquake Hazards Program](https://earthquake.usgs.gov/earthquakes/feed/) (public domain).*
