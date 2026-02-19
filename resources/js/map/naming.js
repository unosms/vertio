export const CABLE_NAME_PREFIX = "CBL";
export const LEGACY_CABLE_NAME_PREFIX = "CABLE";
export const CABLE_NAME_MIN_DIGITS = 3;
export const CABLE_NAME_MAX_DIGITS = 5;

export const ASSET_NAME_MIN_DIGITS = 3;
export const ASSET_NAME_MAX_DIGITS = 5;
export const ASSET_NAME_PREFIXES = {
    site: "SITE",
    manhole: "MAN",
    tower: "TWR",
    building: "BLD",
};

export function getAssetNamePrefix(kind) {
    return ASSET_NAME_PREFIXES[String(kind || "").toLowerCase()] || "AST";
}

export function formatAssetNameNumber(value, minDigits = ASSET_NAME_MIN_DIGITS) {
    const numeric = Number(value);
    if (!Number.isFinite(numeric) || numeric <= 0) {
        return "001";
    }
    const asInt = Math.floor(numeric);
    const digits = String(asInt);
    const width = Math.max(minDigits, digits.length);
    return digits.padStart(width, "0");
}

export function parseAssetNameNumber(name, prefix) {
    if (!name || !prefix) {
        return null;
    }
    const trimmed = String(name).trim();
    if (!trimmed) {
        return null;
    }
    const upper = trimmed.toUpperCase();
    if (!upper.startsWith(`${String(prefix).toUpperCase()}-`)) {
        return null;
    }
    const match = trimmed.match(/(\d+)$/);
    if (!match || match[1].length > ASSET_NAME_MAX_DIGITS) {
        return null;
    }
    const parsed = Number.parseInt(match[1], 10);
    return Number.isFinite(parsed) ? parsed : null;
}

export function getNextAssetName(kind, names = []) {
    const prefix = getAssetNamePrefix(kind);
    const normalizedExisting = new Set(
        (names || [])
            .map((name) => String(name || "").trim().toUpperCase())
            .filter(Boolean),
    );
    let max = 0;
    let count = 0;
    (names || []).forEach((name) => {
        const parsed = parseAssetNameNumber(name, prefix);
        if (!Number.isFinite(parsed)) {
            return;
        }
        count += 1;
        max = Math.max(max, parsed);
    });
    let next = max > 0 ? max + 1 : Math.max(count + 1, 1);
    let candidate = `${prefix}-${formatAssetNameNumber(next)}`;
    while (normalizedExisting.has(candidate.toUpperCase())) {
        next += 1;
        candidate = `${prefix}-${formatAssetNameNumber(next)}`;
    }
    return candidate;
}

export function formatCableNumber(value, minDigits = CABLE_NAME_MIN_DIGITS) {
    const numeric = Number(value);
    if (!Number.isFinite(numeric) || numeric <= 0) {
        return "001";
    }
    const asInt = Math.floor(numeric);
    const digits = String(asInt);
    const width = Math.max(minDigits, digits.length);
    return digits.padStart(width, "0");
}

export function parseCableNameNumber(name) {
    if (!name) {
        return null;
    }
    const trimmed = String(name).trim();
    if (!trimmed) {
        return null;
    }
    const upper = trimmed.toUpperCase();
    if (
        !upper.startsWith(CABLE_NAME_PREFIX) &&
        !upper.startsWith(LEGACY_CABLE_NAME_PREFIX)
    ) {
        return null;
    }
    const match = trimmed.match(/(\d+)$/);
    if (!match) {
        return null;
    }
    if (match[1].length > CABLE_NAME_MAX_DIGITS) {
        return null;
    }
    const num = Number.parseInt(match[1], 10);
    return Number.isFinite(num) ? num : null;
}

export function getNextCableName(names = []) {
    let max = 0;
    let count = 0;
    (names || []).forEach((name) => {
        if (!name) {
            return;
        }
        const trimmed = String(name).trim();
        if (!trimmed) {
            return;
        }
        const upper = trimmed.toUpperCase();
        if (
            !upper.startsWith(CABLE_NAME_PREFIX) &&
            !upper.startsWith(LEGACY_CABLE_NAME_PREFIX)
        ) {
            return;
        }
        count += 1;
        const num = parseCableNameNumber(trimmed);
        if (Number.isFinite(num)) {
            max = Math.max(max, num);
        }
    });
    const next = max > 0 ? max + 1 : Math.max(count, 1);
    return `${CABLE_NAME_PREFIX}-${formatCableNumber(next)}`;
}

export function formatCableFallbackName(id) {
    return `${CABLE_NAME_PREFIX}-${formatCableNumber(id)}`;
}
