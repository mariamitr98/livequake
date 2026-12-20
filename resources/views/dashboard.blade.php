<x-layouts::app :title="__('LiveQuake Dashboard')">
    <div data-earthquake-dashboard class="mx-auto w-full max-w-[1800px] space-y-6 p-4 md:p-6">
        {{-- Header --}}
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-white">
                    Earthquake Monitoring
                </h1>
                <p class="mt-1 text-sm text-zinc-400">
                    Real-time global seismic activity
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <div class="flex items-center gap-2 rounded-lg border border-zinc-700 bg-zinc-900 px-3 py-2">
                    <span id="live-indicator" class="h-2 w-2 rounded-full bg-zinc-500"></span>
                    <span id="live-status" class="text-xs font-medium text-zinc-300">
                        Connecting...
                    </span>
                </div>

                <button id="refresh-dashboard" type="button"
                    class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-blue-500">
                    Refresh dashboard
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border border-zinc-800 bg-zinc-900 p-5">
                <p class="text-sm text-zinc-400">Earthquakes · Last 24h</p>
                <p id="stat-24-total" class="mt-3 text-3xl font-bold text-white">—</p>
                <p class="mt-2 text-xs text-zinc-500">Recorded events</p>
            </div>

            <div class="rounded-xl border border-zinc-800 bg-zinc-900 p-5">
                <p class="text-sm text-zinc-400">Magnitude 4.0+</p>
                <p id="stat-24-strong" class="mt-3 text-3xl font-bold text-orange-400">—</p>
                <p class="mt-2 text-xs text-zinc-500">Last 24 hours</p>
            </div>

            <div class="rounded-xl border border-zinc-800 bg-zinc-900 p-5">
                <p class="text-sm text-zinc-400">Maximum Magnitude</p>
                <p id="stat-24-max" class="mt-3 text-3xl font-bold text-red-400">—</p>
                <p class="mt-2 text-xs text-zinc-500">Last 24 hours</p>
            </div>

            <div class="rounded-xl border border-zinc-800 bg-zinc-900 p-5">
                <p class="text-sm text-zinc-400">Average Magnitude</p>
                <p id="stat-24-average" class="mt-3 text-3xl font-bold text-blue-400">—</p>
                <p class="mt-2 text-xs text-zinc-500">Last 24 hours</p>
            </div>
        </div>

        {{-- Map --}}
        <section class="overflow-hidden rounded-xl border border-zinc-800 bg-zinc-900">
            <div class="flex flex-col justify-between gap-3 border-b border-zinc-800 p-5 sm:flex-row sm:items-center">
                <div>
                    <h2 class="font-semibold text-white">Global Earthquake Map</h2>
                    <p class="mt-1 text-xs text-zinc-400">
                        Latest 500 earthquakes with available coordinates
                    </p>
                </div>

                <div class="flex flex-wrap gap-3 text-xs text-zinc-400">
                    <span class="flex items-center gap-2">
                        <span class="h-2.5 w-2.5 rounded-full bg-green-500"></span>
                        Below 3.0
                    </span>
                    <span class="flex items-center gap-2">
                        <span class="h-2.5 w-2.5 rounded-full bg-yellow-500"></span>
                        3.0 – 4.9
                    </span>
                    <span class="flex items-center gap-2">
                        <span class="h-2.5 w-2.5 rounded-full bg-red-500"></span>
                        5.0+
                    </span>
                </div>
            </div>

            {{-- isolate contains the z-indexes of the Leaflet panes, so they
                 can never paint above the navigation sidebar --}}
            <div id="earthquake-map" class="relative isolate z-0 h-[420px] w-full bg-zinc-950 md:h-[540px]"></div>
        </section>

        {{-- Charts --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
            <section class="rounded-xl border border-zinc-800 bg-zinc-900 p-5 xl:col-span-2">
                <h2 class="font-semibold text-white">Seismic Activity</h2>
                <p class="mt-1 text-xs text-zinc-400">Earthquakes per hour · Last 24 hours</p>
                <div class="relative mt-5 h-[280px]">
                    <canvas id="hourly-chart"></canvas>
                </div>
            </section>

            <section class="rounded-xl border border-zinc-800 bg-zinc-900 p-5">
                <h2 class="font-semibold text-white">Magnitude Distribution</h2>
                <p class="mt-1 text-xs text-zinc-400">Earthquakes by magnitude · Last 7 days</p>
                <div class="relative mt-5 h-[260px]">
                    <canvas id="magnitude-chart"></canvas>
                </div>
            </section>

            <section class="rounded-xl border border-zinc-800 bg-zinc-900 p-5">
                <h2 class="font-semibold text-white">Depth Distribution</h2>
                <p class="mt-1 text-xs text-zinc-400">Earthquakes by depth · Last 7 days</p>
                <div class="relative mt-5 h-[260px]">
                    <canvas id="depth-chart"></canvas>
                </div>
            </section>
        </div>

        {{-- Recent Earthquakes --}}
        <livewire:dashboard />
    </div>
</x-layouts::app>
