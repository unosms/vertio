import {
    searchBtn,
    searchInput,
    searchResultsEl,
    searchWrap,
} from "./elements.js";
import { escapeHtml } from "./utils.js";

let mapRef = null;
let maplibreRef = null;
let getLocalResultsRef = null;
let onSelectResultRef = null;
let searchDebounce = null;
let searchMarker = null;
let searchToken = 0;
let searchResults = [];

function setSearchResults(items) {
    searchResults = items || [];
    if (!searchResultsEl) {
        return;
    }
    if (!searchResults.length) {
        searchResultsEl.innerHTML =
            '<div class="panel-search__empty">No results found.</div>';
        searchResultsEl.classList.add("is-open");
        return;
    }

    searchResultsEl.innerHTML = searchResults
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
    searchResultsEl.classList.add("is-open");

    const buttons = searchResultsEl.querySelectorAll("[data-search-index]");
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
    if (!searchResultsEl) return;
    searchResultsEl.innerHTML = "";
    searchResultsEl.classList.remove("is-open");
}

function setSearchMarker(lng, lat) {
    if (!Number.isFinite(lng) || !Number.isFinite(lat)) return;
    if (!maplibreRef || !mapRef) return;
    if (!searchMarker) {
        searchMarker = new maplibreRef.Marker({ color: "#f97316" });
    }
    searchMarker.setLngLat([lng, lat]).addTo(mapRef);
}

async function selectSearchResult(result) {
    if (!mapRef) {
        return;
    }
    const lng = Number(result.lon);
    const lat = Number(result.lat);
    if (Number.isFinite(lng) && Number.isFinite(lat)) {
        mapRef.flyTo({
            center: [lng, lat],
            zoom: Math.max(mapRef.getZoom(), 16),
        });
        setSearchMarker(lng, lat);
    }
    if (onSelectResultRef) {
        try {
            await onSelectResultRef(result);
        } catch (err) {
            console.error(err);
        }
    }
    if (searchInput) {
        searchInput.value = result.display_name || searchInput.value;
    }
    clearSearchResults();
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
        if (token !== searchToken) {
            return null;
        }
        return results || [];
    } catch (err) {
        console.error(err);
        if (token !== searchToken) {
            return null;
        }
        return null;
    }
}

async function runSearch(query) {
    if (!query) {
        clearSearchResults();
        return;
    }
    const token = ++searchToken;
    let localResults = [];
    if (getLocalResultsRef) {
        try {
            localResults = await Promise.resolve(getLocalResultsRef(query));
        } catch (err) {
            console.error(err);
            localResults = [];
        }
    }
    if (token !== searchToken) {
        return;
    }
    const remoteResults = await fetchLocationResults(query, token);
    if (token !== searchToken) {
        return;
    }
    const combined = [
        ...(localResults || []),
        ...(remoteResults || []),
    ];
    if (!combined.length && remoteResults === null) {
        if (searchResultsEl) {
            searchResultsEl.innerHTML =
                '<div class="panel-search__empty">Search is unavailable right now.</div>';
            searchResultsEl.classList.add("is-open");
        }
        return;
    }
    setSearchResults(combined);
}

export function initMapSearch({ map, maplibregl, getLocalResults, onSelectResult }) {
    if (!searchInput || !searchBtn) return;
    mapRef = map;
    maplibreRef = maplibregl;
    getLocalResultsRef = getLocalResults;
    onSelectResultRef = onSelectResult;

    searchBtn.onclick = () => {
        const query = searchInput.value.trim();
        runSearch(query);
    };

    searchInput.addEventListener("input", () => {
        const query = searchInput.value.trim();
        if (!query) {
            clearSearchResults();
            return;
        }
        if (searchDebounce) {
            window.clearTimeout(searchDebounce);
        }
        searchDebounce = window.setTimeout(() => {
            runSearch(query);
        }, 300);
    });

    searchInput.addEventListener("keydown", (event) => {
        if (event.key === "Enter") {
            event.preventDefault();
            if (searchResults.length) {
                void selectSearchResult(searchResults[0]);
                return;
            }
            runSearch(searchInput.value.trim());
        }
        if (event.key === "Escape") {
            clearSearchResults();
        }
    });

    if (searchWrap) {
        document.addEventListener("click", (event) => {
            if (!searchWrap.contains(event.target)) {
                clearSearchResults();
            }
        });
    }
}
