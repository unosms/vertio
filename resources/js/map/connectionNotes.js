export function parsePercentFromNote(note) {
    if (!note) {
        return null;
    }
    const match = String(note).match(/(\d+(?:\.\d+)?)\s*%/);
    if (!match) {
        return null;
    }
    const value = Number(match[1]);
    return Number.isFinite(value) ? value : null;
}

export function stripPowerFromNote(note) {
    if (!note) {
        return "";
    }
    return String(note)
        .replace(/power\s*:\s*\d+(?:\.\d+)?\s*%/i, "")
        .replace(/^[\s|:-]+|[\s|:-]+$/g, "")
        .trim();
}

export function formatPowerValue(value) {
    if (!Number.isFinite(value)) {
        return null;
    }
    const rounded =
        value >= 10 ? Math.round(value * 10) / 10 : Math.round(value * 100) / 100;
    return rounded % 1 === 0 ? String(rounded.toFixed(0)) : String(rounded);
}

export function buildConnectionNote(label, powerPercent) {
    const cleanLabel = String(label || "").trim();
    const hasPower = Number.isFinite(powerPercent);
    if (!hasPower && !cleanLabel) {
        return null;
    }
    if (hasPower && !cleanLabel) {
        return `Power: ${formatPowerValue(powerPercent)}%`;
    }
    if (!hasPower) {
        return cleanLabel;
    }
    return `Power: ${formatPowerValue(powerPercent)}% | ${cleanLabel}`;
}
