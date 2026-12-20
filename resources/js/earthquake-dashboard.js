import L from "leaflet";
import "leaflet/dist/leaflet.css";
import "../css/earthquake-dashboard.css";
import Chart from "chart.js/auto";

const dashboard = document.querySelector("[data-earthquake-dashboard]");

if (dashboard) {
    const API = {
        statistics: "/api/earthquakes/statistics",
        map: "/api/earthquakes/map",
    };

    let earthquakeMap = null;
    let earthquakeMarkers = null;
    let hourlyChart = null;
    let magnitudeChart = null;
    let depthChart = null;
    let isRefreshing = false;

    Chart.defaults.color = "#a1a1aa";
    Chart.defaults.borderColor = "rgba(161, 161, 170, 0.15)";
    Chart.defaults.font.family = "Instrument Sans, sans-serif";

    const elements = {
        total: document.getElementById("stat-24-total"),
        strong: document.getElementById("stat-24-strong"),
        maximum: document.getElementById("stat-24-max"),
        average: document.getElementById("stat-24-average"),
        refresh: document.getElementById("refresh-dashboard"),
        liveIndicator: document.getElementById("live-indicator"),
        liveStatus: document.getElementById("live-status"),
    };

    async function fetchJson(url) {
        const response = await fetch(url, {
            headers: {
                Accept: "application/json",
                "X-Requested-With": "XMLHttpRequest",
            },
        });

        if (!response.ok) {
            throw new Error(`Request failed: ${response.status}`);
        }

        return response.json();
    }
    function formatNumber(value, decimals = 0) {
        if (value === null || value === undefined || value === "") {
            return "—";
        }

        const number = Number(value);

        if (!Number.isFinite(number)) {
            return "—";
        }

        return number.toFixed(decimals);
    }

    function formatDate(value, timeZone = "UTC") {
        if (!value) return "—";

        const date = new Date(value);

        if (Number.isNaN(date.getTime())) {
            return "—";
        }

        return new Intl.DateTimeFormat("en-GB", {
            dateStyle: "medium",
            timeStyle: "medium",
            timeZone,
        }).format(date);
    }

    function setLiveStatus(connected, message) {
        if (elements.liveIndicator) {
            elements.liveIndicator.className = connected
                ? "h-2 w-2 rounded-full bg-green-500"
                : "h-2 w-2 rounded-full bg-red-500";
        }

        if (elements.liveStatus) {
            elements.liveStatus.textContent = message;
        }
    }

    // --------------------------------------------------
    // Map
    // --------------------------------------------------

    function initializeMap() {
        const container = document.getElementById("earthquake-map");

        if (!container || earthquakeMap) return;

        earthquakeMap = L.map(container, {
            zoomControl: true,
            worldCopyJump: true,
        }).setView([20, 0], 2);

        L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
            attribution:
                '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
            maxZoom: 19,
        }).addTo(earthquakeMap);

        earthquakeMarkers = L.layerGroup().addTo(earthquakeMap);
    }

    function getMagnitudeColor(magnitude) {
        if (magnitude >= 5) return "#ef4444";
        if (magnitude >= 3) return "#eab308";

        return "#22c55e";
    }

    function createEarthquakePopup(earthquake, isLatest = false) {
        const wrapper = document.createElement("div");
        wrapper.className = "earthquake-popup";

        // Header
        const header = document.createElement("div");
        header.className = "earthquake-popup__header";

        // Magnitude
        const magnitude = document.createElement("div");
        magnitude.className = "earthquake-popup__magnitude";

        magnitude.style.setProperty(
            "--magnitude-color",
            getMagnitudeColor(Number(earthquake.magnitude)),
        );

        const magnitudeValue = document.createElement("strong");
        magnitudeValue.textContent = formatNumber(earthquake.magnitude, 2);

        const magnitudeLabel = document.createElement("span");
        magnitudeLabel.textContent = "Magnitude";

        magnitude.append(magnitudeValue, magnitudeLabel);

        // Location
        const location = document.createElement("div");
        location.className = "earthquake-popup__location";

        const eventLabel = document.createElement("span");

        eventLabel.className = "earthquake-popup__eyebrow";

        eventLabel.textContent = isLatest
            ? "Latest earthquake"
            : "Earthquake event";

        if (isLatest) {
            eventLabel.classList.add("earthquake-popup__eyebrow--latest");
        }

        const place = document.createElement("strong");
        place.textContent = earthquake.place || "Unknown location";

        location.append(eventLabel, place);
        header.append(magnitude, location);

        // Depth
        const depth = document.createElement("div");
        depth.className = "earthquake-popup__depth";

        const depthLabel = document.createElement("span");
        depthLabel.textContent = "Depth";

        const depthValue = document.createElement("strong");
        const formattedDepth = formatNumber(earthquake.depth, 1);

        depthValue.textContent =
            formattedDepth === "—" ? "—" : `${formattedDepth} km`;

        depth.append(depthLabel, depthValue);

        // Date and time
        const dates = document.createElement("div");
        dates.className = "earthquake-popup__dates";

        const utc = document.createElement("div");
        utc.className = "earthquake-popup__date";

        const utcLabel = document.createElement("span");
        utcLabel.textContent = "UTC";

        const utcValue = document.createElement("strong");
        utcValue.textContent = formatDate(earthquake.occurred_at, "UTC");

        utc.append(utcLabel, utcValue);

        const greece = document.createElement("div");
        greece.className =
            "earthquake-popup__date earthquake-popup__date--local";

        const greeceLabel = document.createElement("span");
        greeceLabel.textContent = "Greece time";

        const greeceValue = document.createElement("strong");
        greeceValue.textContent = formatDate(
            earthquake.occurred_at,
            "Europe/Athens",
        );

        greece.append(greeceLabel, greeceValue);

        dates.append(utc, greece);

        wrapper.append(header, depth, dates);

        // USGS link
        if (
            typeof earthquake.url === "string" &&
            earthquake.url.startsWith("https://earthquake.usgs.gov/")
        ) {
            const link = document.createElement("a");
            link.href = earthquake.url;
            link.target = "_blank";
            link.rel = "noopener noreferrer";
            link.className = "earthquake-popup__link";
            link.textContent = "View earthquake on USGS ↗";

            wrapper.append(link);
        }

        return wrapper;
    }

    function updateMap(earthquakes) {
        initializeMap();

        if (!earthquakeMarkers) return;

        earthquakeMarkers.clearLayers();

        let latestMarker = null;

        earthquakes.forEach((earthquake) => {
            const latitude = Number(earthquake.latitude);
            const longitude = Number(earthquake.longitude);
            const magnitude = Number(earthquake.magnitude);

            if (
                !Number.isFinite(latitude) ||
                !Number.isFinite(longitude) ||
                !Number.isFinite(magnitude) ||
                latitude < -90 ||
                latitude > 90 ||
                longitude < -180 ||
                longitude > 180
            ) {
                return;
            }

            // The API returns earthquakes ordered by occurrence time.
            const isLatest = latestMarker === null;

            const radius = Math.min(14, Math.max(4, 4 + magnitude * 1.5));

            const color = getMagnitudeColor(magnitude);

            // Highlight the latest earthquake.
            if (isLatest) {
                const pulse = L.circleMarker([latitude, longitude], {
                    radius: radius + 5,
                    className: "earthquake-marker-pulse",
                    color: "#60a5fa",
                    weight: 2,
                    fill: false,
                    interactive: false,
                });

                earthquakeMarkers.addLayer(pulse);
            }

            const marker = L.circleMarker([latitude, longitude], {
                radius,
                color,
                fillColor: color,
                fillOpacity: 0.7,
                weight: 1,
            });

            marker.bindPopup(createEarthquakePopup(earthquake, isLatest), {
                className: "livequake-popup",
                minWidth: 240,
                maxWidth: 300,
                closeButton: true,
                autoPanPadding: [20, 20],
            });

            earthquakeMarkers.addLayer(marker);

            if (isLatest) {
                latestMarker = marker;
            }
        });

        latestMarker?.bringToFront();

        setTimeout(() => earthquakeMap.invalidateSize(), 100);
    }

    // --------------------------------------------------
    // Statistics and charts
    // --------------------------------------------------

    function updateStatistics(statistics) {
        const last24 = statistics.last_24_hours || {};

        if (elements.total) {
            elements.total.textContent = formatNumber(last24.total);
        }

        if (elements.strong) {
            elements.strong.textContent = formatNumber(last24.strong);
        }

        if (elements.maximum) {
            elements.maximum.textContent = formatNumber(
                last24.maximum_magnitude,
                1,
            );
        }

        if (elements.average) {
            elements.average.textContent = formatNumber(
                last24.average_magnitude,
                2,
            );
        }
    }

    function createChartOptions() {
        return {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false,
                },
            },
            scales: {
                x: {
                    grid: {
                        display: false,
                    },
                    ticks: {
                        maxRotation: 0,
                        autoSkip: true,
                    },
                },
                y: {
                    beginAtZero: true,
                    ticks: {
                        precision: 0,
                    },
                },
            },
        };
    }

    function getHourlyData(items) {
        const values = new Map();

        items.forEach((item) => {
            const date = new Date(item.hour);

            if (!Number.isNaN(date.getTime())) {
                values.set(
                    date.toISOString().slice(0, 13),
                    Number(item.total) || 0,
                );
            }
        });

        const currentHour = new Date();
        currentHour.setUTCMinutes(0, 0, 0);

        const labels = [];
        const totals = [];

        for (let i = 23; i >= 0; i--) {
            const hour = new Date(currentHour.getTime() - i * 60 * 60 * 1000);

            const key = hour.toISOString().slice(0, 13);

            labels.push(
                hour.toLocaleTimeString("en-GB", {
                    hour: "2-digit",
                    minute: "2-digit",
                    timeZone: "UTC",
                }),
            );

            totals.push(values.get(key) || 0);
        }

        return { labels, totals };
    }

    function updateCharts(statistics) {
        const charts = statistics.charts || {};

        const hourlyCanvas = document.getElementById("hourly-chart");
        const magnitudeCanvas = document.getElementById("magnitude-chart");
        const depthCanvas = document.getElementById("depth-chart");

        if (hourlyCanvas) {
            const hourly = getHourlyData(charts.hourly || []);

            if (hourlyChart) hourlyChart.destroy();

            hourlyChart = new Chart(hourlyCanvas, {
                type: "line",
                data: {
                    labels: hourly.labels,
                    datasets: [
                        {
                            label: "Earthquakes",
                            data: hourly.totals,
                            borderColor: "#3b82f6",
                            backgroundColor: "rgba(59, 130, 246, 0.12)",
                            fill: true,
                            tension: 0.35,
                            pointRadius: 2,
                        },
                    ],
                },
                options: createChartOptions(),
            });
        }

        if (magnitudeCanvas) {
            if (magnitudeChart) magnitudeChart.destroy();

            const items = charts.magnitude_distribution || [];

            magnitudeChart = new Chart(magnitudeCanvas, {
                type: "bar",
                data: {
                    labels: items.map((item) => item.label),
                    datasets: [
                        {
                            label: "Earthquakes",
                            data: items.map((item) => Number(item.total) || 0),
                            backgroundColor: "#f97316",
                            borderRadius: 5,
                        },
                    ],
                },
                options: createChartOptions(),
            });
        }

        if (depthCanvas) {
            if (depthChart) depthChart.destroy();

            const items = charts.depth_distribution || [];

            depthChart = new Chart(depthCanvas, {
                type: "doughnut",
                data: {
                    labels: items.map((item) => item.label),
                    datasets: [
                        {
                            data: items.map((item) => Number(item.total) || 0),
                            backgroundColor: [
                                "#3b82f6",
                                "#06b6d4",
                                "#8b5cf6",
                                "#f59e0b",
                            ],
                            borderColor: "#18181b",
                            borderWidth: 3,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: "bottom",
                        },
                    },
                },
            });
        }
    }

    // --------------------------------------------------
    // Refresh all dashboard data
    // --------------------------------------------------

    async function refreshDashboard() {
        if (isRefreshing) return;

        isRefreshing = true;

        if (elements.refresh) {
            elements.refresh.disabled = true;
            elements.refresh.textContent = "Refreshing...";
        }

        try {
            const [statistics, map] = await Promise.all([
                fetchJson(API.statistics),
                fetchJson(API.map),
            ]);

            updateStatistics(statistics);
            updateCharts(statistics);
            updateMap(map.data || []);
        } catch (error) {
            console.error("LiveQuake dashboard refresh failed:", error);
        } finally {
            isRefreshing = false;

            if (elements.refresh) {
                elements.refresh.disabled = false;
                elements.refresh.textContent = "Refresh dashboard";
            }
        }
    }

    // --------------------------------------------------
    // Event listeners
    // --------------------------------------------------

    elements.refresh?.addEventListener("click", () => {
        refreshDashboard();

        window.Livewire?.dispatch("earthquakes-synced");
    });

    // --------------------------------------------------
    // Reverb connection status and live earthquake updates
    // --------------------------------------------------

    if (window.Echo?.connector?.pusher?.connection) {
        const connection = window.Echo.connector.pusher.connection;

        connection.bind("connected", () => {
            setLiveStatus(true, "Live updates connected");
        });

        connection.bind("disconnected", () => {
            console.warn("[Reverb] Disconnected");
            setLiveStatus(false, "Live updates disconnected");
        });

        connection.bind("unavailable", () => {
            console.error("[Reverb] Connection unavailable");
            setLiveStatus(false, "Live updates unavailable");
        });

        connection.bind("error", (error) => {
            console.error("[Reverb] Connection error:", error);
            setLiveStatus(false, "Live connection error");
        });

        window.Echo.channel("earthquakes").listen(".earthquakes.synced", () => {
            refreshDashboard();
            window.Livewire?.dispatch("earthquakes-synced");
        });
    } else {
        setLiveStatus(false, "Live updates unavailable");
        console.error("[Reverb] Echo or Pusher is not initialized");
    }

    // Initial load.
    initializeMap();
    refreshDashboard();
}
