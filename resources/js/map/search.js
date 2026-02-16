import {
    assetSearchBtn,
    assetSearchInput,
    assetSearchResultsEl,
    assetSearchWrap,
    locationSearchBtn,
    locationSearchInput,
    locationSearchResultsEl,
    locationSearchWrap,
} from "./elements.js";
import { escapeHtml } from "./utils.js";

function createSearchController({
    input,
    button,
    resultsEl,
    wrap,
    map,
    maplibregl,
    getLocalResults,
    getRemoteResults,
    onSelectResult,
    markerColor = "#f97316",
    emptyText = "No results found.",
    errorText = "Search is unavailable right now.",
}) {
    if (!input || !button || !resultsEl) {
        return;
    }

    let searchDebounce = null;
    let searchMarker = null;
    let searchMarkerTimer = null;
    let markerDismissBound = false;
    let searchToken = 0;
    let searchResults = [];

    function setSearchResults(items) {
        searchResults = items || [];
        if (!searchResults.length) {
            resultsEl.innerHTML = `<div class="panel-search__empty">${escapeHtml(
                emptyText,
            )}</div>`;
            resultsEl.classList.add("is-open");
            return;
        }

        resultsEl.innerHTML = searchResults
            .map((item, index) => {
                const name = item.display_name || "Result";
                const type = item.type || item.class || "";
                const label = type ? `${type}` : "";
                return `
        <button class="panel-search__item" data-search-index="${index}" type="button">
          ${escapeHtml(name)}
          ${label ? `<small>${escapeHtml(label)}</small>` : ""}
        </button>
      `;
            })
            .join("");
        resultsEl.classList.add("is-open");

        const buttons = resultsEl.querySelectorAll("[data-search-index]");
        buttons.forEach((btn) => {
            btn.onclick = () => {
                const idx = Number(btn.getAttribute("data-search-index"));
                const result = searchResults[idx];
                if (result) {
                    void selectSearchResult(result);
                }
            };
        });
    }

    function clearSearchResults() {
        searchResults = [];
        resultsEl.innerHTML = "";
        resultsEl.classList.remove("is-open");
    }

    function clearSearchMarker() {
        if (searchMarkerTimer) {
            window.clearTimeout(searchMarkerTimer);
            searchMarkerTimer = null;
        }
        if (searchMarker) {
            searchMarker.remove();
            searchMarker = null;
        }
    }

    function scheduleSearchMarkerClear(delayMs = 6000) {
        if (searchMarkerTimer) {
            window.clearTimeout(searchMarkerTimer);
        }
        searchMarkerTimer = window.setTimeout(() => {
            clearSearchMarker();
        }, delayMs);
    }

    function bindMarkerDismissHandlers() {
        if (!map || markerDismissBound) {
            return;
        }
        markerDismissBound = true;
        const dismiss = () => clearSearchMarker();
        [
            "dragstart",
            "zoomstart",
            "rotatestart",
            "pitchstart",
            "click",
        ].forEach((eventName) => {
            map.on(eventName, dismiss);
        });
    }

    function setSearchMarker(lng, lat) {
        if (!Number.isFinite(lng) || !Number.isFinite(lat)) return;
        if (!maplibregl || !map || !markerColor) return;
        bindMarkerDismissHandlers();
        if (!searchMarker) {
            searchMarker = new maplibregl.Marker({ color: markerColor });
        }
        searchMarker.setLngLat([lng, lat]).addTo(map);
    }

    async function selectSearchResult(result) {
        if (!map) {
            return;
        }
        const lng = Number(result.lon);
        const lat = Number(result.lat);
        if (Number.isFinite(lng) && Number.isFinite(lat)) {
            map.flyTo({
                center: [lng, lat],
                zoom: Math.max(map.getZoom(), 16),
            });
            setSearchMarker(lng, lat);
            let autoClearArmed = false;
            const armAutoClear = () => {
                if (autoClearArmed) {
                    return;
                }
                autoClearArmed = true;
                scheduleSearchMarkerClear(3200);
            };
            map.once("moveend", armAutoClear);
            window.setTimeout(armAutoClear, 1700);
        }
        if (onSelectResult) {
            try {
                await onSelectResult(result);
            } catch (err) {
                console.error(err);
            }
        }
        input.value = result.display_name || input.value;
        clearSearchResults();
    }

    async function runSearch(query) {
        if (!query) {
            clearSearchResults();
            return;
        }
        const token = ++searchToken;
        let localResults = [];
        if (getLocalResults) {
            try {
                localResults = await Promise.resolve(getLocalResults(query));
            } catch (err) {
                console.error(err);
                localResults = [];
            }
        }
        if (token !== searchToken) {
            return;
        }
        let remoteResults = [];
        let remoteFailed = false;
        if (getRemoteResults) {
            const remote = await getRemoteResults(query, token);
            if (remote === null) {
                remoteFailed = true;
                remoteResults = [];
            } else {
                remoteResults = remote || [];
            }
        }
        if (token !== searchToken) {
            return;
        }
        const combined = [
            ...(localResults || []),
            ...(remoteResults || []),
        ];
        if (!combined.length) {
            resultsEl.innerHTML = `<div class="panel-search__empty">${escapeHtml(
                remoteFailed ? errorText : emptyText,
            )}</div>`;
            resultsEl.classList.add("is-open");
            return;
        }
        setSearchResults(combined);
    }

    button.onclick = () => {
        const query = input.value.trim();
        runSearch(query);
    };

    input.addEventListener("input", () => {
        const query = input.value.trim();
        if (!query) {
            clearSearchResults();
            clearSearchMarker();
            return;
        }
        if (searchDebounce) {
            window.clearTimeout(searchDebounce);
        }
        searchDebounce = window.setTimeout(() => {
            runSearch(query);
        }, 300);
    });

    input.addEventListener("keydown", (event) => {
        if (event.key === "Enter") {
            event.preventDefault();
            if (searchResults.length) {
                void selectSearchResult(searchResults[0]);
                return;
            }
            runSearch(input.value.trim());
        }
        if (event.key === "Escape") {
            clearSearchResults();
            clearSearchMarker();
        }
    });

    if (wrap) {
        document.addEventListener("click", (event) => {
            if (!wrap.contains(event.target)) {
                clearSearchResults();
            }
        });
    }
}

async function fetchLocationResults(query, token) {
    if (!query) {
        return [];
    }
    const url =
        "https://nominatim.openstreetmap.org/search?format=jsonv2&limit=6&addressdetails=1&q=" +
        encodeURIComponent(query);
    try {
        const res = await fetch(url, {
            headers: {
                Accept: "application/json",
            },
        });
        if (!res.ok) {
            throw new Error(`Search failed (${res.status})`);
        }
        const results = await res.json();
        if (token !== undefined && token !== null) {
            return results || [];
        }
        return results || [];
    } catch (err) {
        console.error(err);
        return null;
    }
}

export function initAssetSearch({
    map,
    maplibregl,
    getLocalResults,
    onSelectResult,
}) {
    createSearchController({
        input: assetSearchInput,
        button: assetSearchBtn,
        resultsEl: assetSearchResultsEl,
        wrap: assetSearchWrap,
        map,
        maplibregl,
        getLocalResults,
        onSelectResult,
        emptyText: "No assets found.",
        errorText: "Asset search is unavailable right now.",
    });
}

export function initLocationSearch({ map, maplibregl }) {
    createSearchController({
        input: locationSearchInput,
        button: locationSearchBtn,
        resultsEl: locationSearchResultsEl,
        wrap: locationSearchWrap,
        map,
        maplibregl,
        getRemoteResults: fetchLocationResults,
        emptyText: "No locations found.",
        errorText: "Location search is unavailable right now.",
    });
}
