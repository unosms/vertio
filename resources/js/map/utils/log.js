export function postUiEvent(action, meta = {}, options = {}) {
    if (!action) {
        return;
    }
    const {
        resolveApiUrl,
        getTool = () => null,
        page = window.location.pathname,
        sendBeacon = navigator?.sendBeacon?.bind(navigator),
        fetchImpl = fetch,
    } = options;
    if (typeof resolveApiUrl !== "function") {
        return;
    }
    const logsUrl = resolveApiUrl("/api/logs");
    const payload = {
        event_type: "ui.event",
        action,
        meta: {
            page,
            tool: getTool() || null,
            ts: new Date().toISOString(),
            ...meta,
        },
    };
    const body = JSON.stringify(payload);
    try {
        if (sendBeacon) {
            const blob = new Blob([body], { type: "application/json" });
            sendBeacon(logsUrl, blob);
            return;
        }
    } catch (err) {
        console.warn("log beacon failed", err);
    }
    fetchImpl(logsUrl, {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
        },
        body,
        keepalive: true,
    }).catch((err) => {
        console.warn("log fetch failed", err);
    });
}

