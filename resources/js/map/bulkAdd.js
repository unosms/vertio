export function getAssetPluralKey(kind) {
    if (kind === "site") return "sites";
    if (kind === "manhole") return "manholes";
    if (kind === "tower") return "towers";
    if (kind === "building") return "buildings";
    return null;
}

export function getExistingAssetNames(kind, mapFeatureData) {
    const key = getAssetPluralKey(kind);
    if (!key || !mapFeatureData?.[key]?.features) {
        return [];
    }
    return mapFeatureData[key].features
        .map((feature) => feature?.properties?.name)
        .filter((name) => name);
}

export function generateBulkNames(
    prefix,
    count,
    existingNames = [],
    nextIncrementalName,
) {
    const base = String(prefix || "Asset");
    const next = nextIncrementalName(base, existingNames, { maxDigits: 5 });
    const match = next.match(/(\d+)$/);
    const start = match ? Number.parseInt(match[1], 10) : 1;
    return Array.from({ length: count }, (_, index) => {
        return `${base}-${start + index}`;
    });
}

export function parseBulkAddLines(lines) {
    const rows = String(lines || "")
        .split(/\r?\n/)
        .map((row) => row.trim())
        .filter((row) => row);
    const entries = [];
    const errors = [];
    rows.forEach((line, index) => {
        const parts = line.split(",").map((part) => part.trim());
        if (parts.length < 2) {
            errors.push(`Line ${index + 1}: expected "lng,lat" or "name,lng,lat".`);
            return;
        }
        let name = "";
        let lng = null;
        let lat = null;
        let customers = null;
        if (parts.length >= 3) {
            name = parts[0];
            lng = parts[1];
            lat = parts[2];
            customers = parts[3] ?? null;
        } else {
            lng = parts[0];
            lat = parts[1];
        }
        const lngNum = Number(lng);
        const latNum = Number(lat);
        if (!Number.isFinite(lngNum) || !Number.isFinite(latNum)) {
            errors.push(`Line ${index + 1}: invalid lng/lat values.`);
            return;
        }
        entries.push({
            name: name || "",
            lng: lngNum,
            lat: latNum,
            customers,
            line: index + 1,
        });
    });
    return { entries, errors };
}
