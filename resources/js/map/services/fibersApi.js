const ALLOWED_CORE_STATUSES = new Set([
    "AVAILABLE",
    "OCCUPIED",
    "DROPPED",
    "SPLICED",
    "RESERVED",
]);

function toPositiveInt(value) {
    const parsed = Number.parseInt(String(value ?? "").trim(), 10);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
}

function normalizeCoreStatus(value) {
    const normalized = String(value || "").trim().toUpperCase();
    if (ALLOWED_CORE_STATUSES.has(normalized)) {
        return normalized;
    }
    return "AVAILABLE";
}

function normalizeCore(core = {}) {
    const fiberId = toPositiveInt(core.fiberId ?? core.fiber_id ?? core.id);
    const tubeIndex = toPositiveInt(core.tubeIndex ?? core.tube_no ?? core.tubeNo);
    const coreIndex = toPositiveInt(core.coreIndex ?? core.core_no ?? core.coreNo);
    const status = normalizeCoreStatus(core.status);
    const color = String(core.coreColor ?? core.color ?? "").trim();

    return {
        fiberId,
        tubeIndex,
        coreIndex,
        color: color || null,
        status,
        isConnected: core.isConnected === true,
    };
}

function normalizeTube(tube = {}) {
    const tubeIndex = toPositiveInt(tube.tubeIndex ?? tube.tube_no ?? tube.tubeNo);
    const tubeColor = String(tube.tubeColor ?? tube.color ?? "").trim();
    const cores = (Array.isArray(tube.cores) ? tube.cores : [])
        .map((core) => normalizeCore({
            ...core,
            tubeIndex: core?.tubeIndex ?? core?.tube_no ?? tubeIndex,
        }))
        .filter((core) => core.fiberId && core.tubeIndex && core.coreIndex)
        .sort((left, right) => left.coreIndex - right.coreIndex);

    return {
        tubeIndex,
        tubeColor: tubeColor || null,
        cores,
    };
}

function buildFlatFibersFromTubes(tubes = []) {
    return tubes.flatMap((tube) =>
        tube.cores.map((core) => ({
            fiberId: core.fiberId,
            tubeIndex: tube.tubeIndex,
            coreIndex: core.coreIndex,
            color: core.color,
            status: core.status,
            isConnected: core.isConnected,
        })),
    );
}

function fallbackCableName(cableId) {
    return Number.isFinite(cableId) && cableId > 0 ? `CBL-${cableId}` : "Cable";
}

export function normalizeTowerCableFibersPayload(payload = {}) {
    const cableRaw = payload?.cable || {};
    const cableId = toPositiveInt(cableRaw.id);
    const tubes = (Array.isArray(payload?.tubes) ? payload.tubes : [])
        .map((tube) => normalizeTube(tube))
        .filter((tube) => tube.tubeIndex && tube.cores.length > 0)
        .sort((left, right) => left.tubeIndex - right.tubeIndex);

    const fibers = buildFlatFibersFromTubes(tubes);
    const fiberCountFromPayload = toPositiveInt(
        cableRaw.fiber_count ?? cableRaw.specs?.fiber_count,
    );
    const tubeCountFromPayload = toPositiveInt(
        cableRaw.tube_count ?? cableRaw.specs?.tube_count,
    );
    const coresPerTube = toPositiveInt(cableRaw.specs?.cores_per_tube);
    const fromType = String(cableRaw?.from?.type || "").trim().toUpperCase();
    const fromId = toPositiveInt(cableRaw?.from?.id);
    const fromName = String(cableRaw?.from?.name || "").trim();

    return {
        towerId: toPositiveInt(payload?.tower_id),
        cable: {
            id: cableId,
            name: String(cableRaw.name || "").trim() || fallbackCableName(cableId),
            fiberCount: fiberCountFromPayload || fibers.length,
            tubeCount: tubeCountFromPayload || tubes.length,
            coresPerTube: coresPerTube || null,
            from: {
                type: fromType || null,
                id: fromId,
                name: fromName || null,
            },
        },
        tubes,
        fibers,
    };
}

export async function fetchTowerCableFibers(api, towerId, cableId) {
    if (typeof api !== "function") {
        throw new Error("API function is required.");
    }

    const t = toPositiveInt(towerId);
    const c = toPositiveInt(cableId);
    if (!t || !c) {
        throw new Error("towerId and cableId are required.");
    }

    const payload = await api(
        `/api/towers/${t}/cables/${c}/fibers`,
        "GET",
        null,
        { silent: true },
    );
    return normalizeTowerCableFibersPayload(payload || {});
}
