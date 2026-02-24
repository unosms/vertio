function toRadians(value) {
    return (Number(value) * Math.PI) / 180;
}

export function haversineDistance(a, b) {
    if (!Array.isArray(a) || !Array.isArray(b)) {
        return 0;
    }
    const lat1 = Number(a[1]);
    const lon1 = Number(a[0]);
    const lat2 = Number(b[1]);
    const lon2 = Number(b[0]);
    if (
        !Number.isFinite(lat1) ||
        !Number.isFinite(lon1) ||
        !Number.isFinite(lat2) ||
        !Number.isFinite(lon2)
    ) {
        return 0;
    }
    const earthRadiusMeters = 6371000;
    const dLat = toRadians(lat2 - lat1);
    const dLon = toRadians(lon2 - lon1);
    const radLat1 = toRadians(lat1);
    const radLat2 = toRadians(lat2);
    const sinDLat = Math.sin(dLat / 2);
    const sinDLon = Math.sin(dLon / 2);
    const h =
        sinDLat * sinDLat +
        Math.cos(radLat1) * Math.cos(radLat2) * sinDLon * sinDLon;
    return 2 * earthRadiusMeters * Math.asin(Math.min(1, Math.sqrt(h)));
}

export function bearingDegrees(a, b) {
    if (!Array.isArray(a) || !Array.isArray(b)) {
        return 0;
    }
    const lat1 = toRadians(Number(a[1]));
    const lat2 = toRadians(Number(b[1]));
    const dLon = toRadians(Number(b[0]) - Number(a[0]));
    if (
        !Number.isFinite(lat1) ||
        !Number.isFinite(lat2) ||
        !Number.isFinite(dLon)
    ) {
        return 0;
    }
    const y = Math.sin(dLon) * Math.cos(lat2);
    const x =
        Math.cos(lat1) * Math.sin(lat2) -
        Math.sin(lat1) * Math.cos(lat2) * Math.cos(dLon);
    const brng = (Math.atan2(y, x) * 180) / Math.PI;
    return (brng + 360) % 360;
}

export function pointAlongSegments(segments, distance) {
    if (!segments?.length || !Number.isFinite(distance)) {
        return null;
    }
    let remaining = distance;
    for (const segment of segments) {
        if (remaining <= segment.len) {
            const t = segment.len > 0 ? remaining / segment.len : 0;
            const lng = segment.a[0] + (segment.b[0] - segment.a[0]) * t;
            const lat = segment.a[1] + (segment.b[1] - segment.a[1]) * t;
            return { lng, lat, bearing: segment.bearing };
        }
        remaining -= segment.len;
    }
    const last = segments[segments.length - 1];
    return {
        lng: last?.b?.[0],
        lat: last?.b?.[1],
        bearing: last?.bearing ?? 0,
    };
}
