function toPositiveInt(value) {
    const parsed = Number.parseInt(String(value ?? "").trim(), 10);
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
}

export function readFiberTubeNo(fiber) {
    return toPositiveInt(fiber?.tube_no ?? fiber?.tubeNo ?? fiber?.tube);
}

export function readFiberCoreNo(fiber, cableFibers = []) {
    const localNo = toPositiveInt(fiber?.local_no ?? fiber?.localNo);
    if (localNo) {
        return localNo;
    }

    const tubeNo = readFiberTubeNo(fiber);
    if (!tubeNo) {
        return toPositiveInt(fiber?.fiber_no ?? fiber?.fiberNo);
    }

    const orderedInTube = (Array.isArray(cableFibers) ? cableFibers : [])
        .filter((candidate) => readFiberTubeNo(candidate) === tubeNo)
        .slice()
        .sort((a, b) => {
            const aNo = Number(a?.fiber_no ?? a?.fiberNo ?? a?.id ?? 0);
            const bNo = Number(b?.fiber_no ?? b?.fiberNo ?? b?.id ?? 0);
            return aNo - bNo;
        });

    const fiberId = Number(fiber?.id);
    const index = orderedInTube.findIndex(
        (candidate) => Number(candidate?.id) === fiberId,
    );
    if (index >= 0) {
        return index + 1;
    }

    return toPositiveInt(fiber?.fiber_no ?? fiber?.fiberNo);
}

export function buildFiberIdentity(fiber, cableFibers = []) {
    const tubeNo = readFiberTubeNo(fiber);
    const coreNo = readFiberCoreNo(fiber, cableFibers);
    return {
        tubeNo: tubeNo || null,
        coreNo: coreNo || null,
    };
}

export function buildFiberIdentityKey(identityOrTubeNo, maybeCoreNo) {
    if (typeof identityOrTubeNo === "object" && identityOrTubeNo) {
        const tubeNo = toPositiveInt(identityOrTubeNo.tubeNo);
        const coreNo = toPositiveInt(identityOrTubeNo.coreNo);
        if (!tubeNo || !coreNo) {
            return null;
        }
        return `${tubeNo}:${coreNo}`;
    }

    const tubeNo = toPositiveInt(identityOrTubeNo);
    const coreNo = toPositiveInt(maybeCoreNo);
    if (!tubeNo || !coreNo) {
        return null;
    }
    return `${tubeNo}:${coreNo}`;
}

export function isSameFiberIdentity(left, right) {
    return !!left && !!right &&
        buildFiberIdentityKey(left) !== null &&
        buildFiberIdentityKey(left) === buildFiberIdentityKey(right);
}

export function toFiberPositiveInt(value) {
    return toPositiveInt(value);
}

export function buildEndpointIdentity(endpoint = {}) {
    const type = String(endpoint?.type || endpoint?.endpointType || "")
        .trim()
        .toUpperCase();
    const id = toPositiveInt(endpoint?.id ?? endpoint?.endpointId);
    const refType = String(endpoint?.refType || endpoint?.endpointRefType || "")
        .trim()
        .toUpperCase();
    if (!type || !id) {
        return null;
    }
    if (type === "PORT") {
        return {
            type: "PORT",
            id,
            refType: refType || "PORT",
        };
    }
    return {
        type: "FIBER",
        id,
        refType: null,
    };
}

export function buildEndpointIdentityKey(endpoint = {}) {
    const normalized = buildEndpointIdentity(endpoint);
    if (!normalized) {
        return null;
    }
    if (normalized.type === "PORT") {
        return `PORT:${normalized.refType}:${normalized.id}`;
    }
    return `FIBER:${normalized.id}`;
}
