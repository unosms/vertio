function toPositiveInt(value) {
    const parsed = Number.parseInt(String(value ?? "").trim(), 10);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
}

function normalizeConnectionRef(ref) {
    const id = toPositiveInt(ref?.id);
    const otherId = toPositiveInt(ref?.otherId);
    const otherType = String(ref?.otherType || "").trim().toUpperCase();
    if (!id || !otherId || !otherType) {
        return null;
    }
    return {
        id,
        otherId,
        otherType,
    };
}

function uniqueConnectionRefs(refs = []) {
    const byId = new Map();
    (Array.isArray(refs) ? refs : []).forEach((ref) => {
        const normalized = normalizeConnectionRef(ref);
        if (!normalized || byId.has(normalized.id)) {
            return;
        }
        byId.set(normalized.id, normalized);
    });
    return Array.from(byId.values());
}

function getFiberRefs(refSource, fiberId) {
    if (typeof refSource === "function") {
        return refSource(fiberId) || [];
    }
    if (refSource instanceof Map) {
        return refSource.get(fiberId) || [];
    }
    if (refSource && typeof refSource === "object") {
        return refSource[fiberId] || refSource[String(fiberId)] || [];
    }
    return [];
}

export function buildClosureFiberViewBuckets(fibers = [], refSource = new Map()) {
    const rows = [];
    const rowByFiberId = new Map();
    const byView = {
        spliced: [],
        split: [],
        empty: [],
    };

    (Array.isArray(fibers) ? fibers : []).forEach((fiber) => {
        const fiberId = toPositiveInt(fiber?.id);
        if (!fiberId) {
            return;
        }

        const refs = uniqueConnectionRefs(getFiberRefs(refSource, fiberId));
        const spliceRefs = refs.filter((ref) => ref.otherType === "FIBER");
        const splitRefs = refs.filter((ref) => ref.otherType === "SPLITTER_PORT");
        const views = [];
        if (spliceRefs.length > 0) {
            views.push("spliced");
        }
        if (splitRefs.length > 0) {
            views.push("split");
        }
        if (refs.length === 0) {
            views.push("empty");
        }

        const row = {
            fiber,
            fiberId,
            refs,
            spliceRefs,
            splitRefs,
            views,
        };
        rows.push(row);
        rowByFiberId.set(fiberId, row);
        views.forEach((view) => {
            byView[view].push(row);
        });
    });

    return {
        rows,
        rowByFiberId,
        byView,
        counts: {
            spliced: byView.spliced.length,
            split: byView.split.length,
            empty: byView.empty.length,
        },
    };
}

