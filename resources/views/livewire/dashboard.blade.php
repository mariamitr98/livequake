<section class="overflow-hidden rounded-xl border border-zinc-800 bg-zinc-900">

    {{-- Header --}}
    <div class="border-b border-zinc-800 p-5">
        <h2 class="font-semibold text-white">
            Recent Earthquakes
        </h2>

        <p class="mt-1 text-xs text-zinc-400">
            Explore and filter recorded seismic events
        </p>
    </div>

    {{-- Filters --}}
    <div class="space-y-4 border-b border-zinc-800 p-5">

        {{-- Search --}}
        <div>
            <label for="earthquake-search" class="mb-1 block text-xs text-zinc-400">
                Location
            </label>

            <input id="earthquake-search" type="search" wire:model.live.debounce.400ms="search"
                placeholder="Search location..."
                class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white placeholder:text-zinc-500" />

            @error('search')
                <p class="mt-1 text-xs text-red-400">
                    {{ $message }}
                </p>
            @enderror
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-6">

            {{-- Magnitude --}}
            <div>
                <label for="minimum-magnitude" class="mb-1 block text-xs text-zinc-400">
                    Magnitude
                </label>

                <select id="minimum-magnitude" wire:model.live="minimumMagnitude"
                    class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white">
                    <option value="">All magnitudes</option>
                    <option value="0">0.0+</option>
                    <option value="2">2.0+</option>
                    <option value="3">3.0+</option>
                    <option value="4">4.0+</option>
                    <option value="5">5.0+</option>
                    <option value="6">6.0+</option>
                    <option value="7">7.0+</option>
                </select>

                @error('minimumMagnitude')
                    <p class="mt-1 text-xs text-red-400">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            {{-- Minimum depth --}}
            <div>
                <label for="minimum-depth" class="mb-1 block text-xs text-zinc-400">
                    Min. depth (km)
                </label>

                <input id="minimum-depth" type="number" step="any" wire:model.live.debounce.400ms="minimumDepth"
                    placeholder="Any"
                    class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white" />

                @error('minimumDepth')
                    <p class="mt-1 text-xs text-red-400">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            {{-- Maximum depth --}}
            <div>
                <label for="maximum-depth" class="mb-1 block text-xs text-zinc-400">
                    Max. depth (km)
                </label>

                <input id="maximum-depth" type="number" step="any" wire:model.live.debounce.400ms="maximumDepth"
                    placeholder="Any"
                    class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white" />

                @error('maximumDepth')
                    <p class="mt-1 text-xs text-red-400">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            {{-- Date from --}}
            <div>
                <label for="date-from" class="mb-1 block text-xs text-zinc-400">
                    From date (UTC)
                </label>

                <input id="date-from" type="date" wire:model.live="dateFrom"
                    class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white" />

                @error('dateFrom')
                    <p class="mt-1 text-xs text-red-400">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            {{-- Date to --}}
            <div>
                <label for="date-to" class="mb-1 block text-xs text-zinc-400">
                    To date (UTC)
                </label>

                <input id="date-to" type="date" wire:model.live="dateTo"
                    class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm text-white" />

                @error('dateTo')
                    <p class="mt-1 text-xs text-red-400">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            {{-- Reset filters --}}
            <div>
                <span class="mb-1 block text-xs text-zinc-400">
                    Actions
                </span>

                <button type="button" wire:click="resetFilters" wire:loading.attr="disabled"
                    class="w-full rounded-lg border border-zinc-700 bg-zinc-800 px-3 py-2 text-sm font-medium text-white transition hover:bg-zinc-700 disabled:opacity-50">
                    Reset filters
                </button>
            </div>

        </div>
    </div>

    {{-- Loading indicator --}}
    <div wire:loading class="w-full">
        <div class="h-0.5 animate-pulse bg-blue-500"></div>
    </div>

    {{-- Earthquakes table: a table on desktop, one card per record on mobile --}}
    <div wire:loading.class="opacity-50" class="overflow-x-auto transition-opacity">
        <table class="w-full text-left text-sm max-md:block">
            <thead class="bg-zinc-950/60 text-xs uppercase text-zinc-500 max-md:hidden">
                <tr>
                    <th class="px-5 py-4 font-medium">Magnitude</th>
                    <th class="px-5 py-4 font-medium">Location</th>
                    <th class="px-5 py-4 font-medium">Depth</th>
                    <th class="px-5 py-4 font-medium">Date & Time (UTC)</th>
                    <th class="px-5 py-4 font-medium">Date & Time (Greece)</th>
                    <th class="px-5 py-4 font-medium">Details</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-zinc-800 max-md:block max-md:space-y-3 max-md:divide-y-0 max-md:p-3">
                @forelse ($earthquakes as $earthquake)
                    <tr wire:key="earthquake-{{ $earthquake->id }}" @class([
                        'transition hover:bg-zinc-800/50',
                        'max-md:block max-md:rounded-xl max-md:border max-md:border-zinc-800 max-md:bg-zinc-950/40 max-md:p-4',
                        'bg-blue-500/5' => $earthquake->id === $latestEarthquakeId,
                        'max-md:border-blue-500/30' => $earthquake->id === $latestEarthquakeId,
                    ])>
                        <td class="max-md:flex max-md:items-center max-md:justify-between max-md:gap-4 max-md:whitespace-normal max-md:px-0 max-md:py-1.5 whitespace-nowrap px-5 py-4">
                            <span class="text-xs uppercase tracking-wide text-zinc-500 md:hidden">Magnitude</span>
                            <span @class([
                                'font-semibold',
                                'text-green-400' => $earthquake->magnitude < 3,
                                'text-yellow-400' =>
                                    $earthquake->magnitude >= 3 && $earthquake->magnitude < 5,
                                'text-red-400' => $earthquake->magnitude >= 5,
                            ])>
                                {{ number_format((float) $earthquake->magnitude, 2) }}
                            </span>
                        </td>

                        <td class="max-md:block max-md:px-0 max-md:py-1.5 px-5 py-4 text-zinc-200">
                            <span class="text-xs uppercase tracking-wide text-zinc-500 md:hidden">Location</span>
                            <div class="flex flex-col items-start gap-1">
                                @if ($earthquake->id === $latestEarthquakeId)
                                    <span
                                        class="inline-flex items-center gap-1.5 rounded-md border border-blue-500/20 bg-blue-500/10 px-2 py-0.5 text-xs font-medium text-blue-400">
                                        <span class="h-1.5 w-1.5 rounded-full bg-blue-400"></span>
                                        Latest
                                    </span>
                                @endif

                                <span>{{ $earthquake->place ?? 'Unknown location' }}</span>
                            </div>
                        </td>

                        <td class="max-md:flex max-md:items-center max-md:justify-between max-md:gap-4 max-md:whitespace-normal max-md:px-0 max-md:py-1.5 whitespace-nowrap px-5 py-4 text-zinc-400">
                            <span class="text-xs uppercase tracking-wide text-zinc-500 md:hidden">Depth</span>
                            <span>{{ $earthquake->depth !== null ? number_format((float) $earthquake->depth, 1) . ' km' : 'N/A' }}</span>
                        </td>

                        <td class="max-md:flex max-md:items-center max-md:justify-between max-md:gap-4 max-md:whitespace-normal max-md:px-0 max-md:py-1.5 whitespace-nowrap px-5 py-4 text-zinc-400">
                            <span class="text-xs uppercase tracking-wide text-zinc-500 md:hidden">UTC</span>
                            <span>{{ $earthquake->occurred_at?->utc()->format('d M Y, H:i:s') ?? 'N/A' }}</span>
                        </td>

                        <td class="max-md:flex max-md:items-center max-md:justify-between max-md:gap-4 max-md:whitespace-normal max-md:px-0 max-md:py-1.5 whitespace-nowrap px-5 py-4 text-zinc-400">
                            <span class="text-xs uppercase tracking-wide text-zinc-500 md:hidden">Greece</span>
                            <span>{{ $earthquake->occurred_at?->setTimezone('Europe/Athens')->format('d M Y, H:i:s') ?? 'N/A' }}</span>
                        </td>

                        <td class="max-md:flex max-md:items-center max-md:justify-between max-md:gap-4 max-md:whitespace-normal max-md:px-0 max-md:py-1.5 whitespace-nowrap px-5 py-4">
                            <span class="text-xs uppercase tracking-wide text-zinc-500 md:hidden">Details</span>
                            @if ($earthquake->url && str_starts_with($earthquake->url, 'https://'))
                                <a href="{{ $earthquake->url }}" target="_blank" rel="noopener noreferrer"
                                    class="text-blue-400 hover:text-blue-300 hover:underline">
                                    USGS
                                </a>
                            @else
                                <span class="text-zinc-500">N/A</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr class="max-md:block">
                        <td colspan="6" class="max-md:block px-5 py-10 text-center text-zinc-500">
                            @if ($errors->any())
                                Please correct the invalid filters.
                            @else
                                No earthquakes found.
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Pagination --}}
    <div class="border-t border-zinc-800 p-5">
        {{ $earthquakes->links() }}
    </div>

</section>
