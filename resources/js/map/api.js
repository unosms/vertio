import { resolveAppUrl } from "../shared/url.js";

export function resolveApiUrl(url) {
    return resolveAppUrl(url);
}

export function createApi(showAlert) {
    return async function api(url, method = "GET", body = null, options = {}) {
        const silent = options.silent === true;
        const requestUrl = resolveApiUrl(url);
        const res = await fetch(requestUrl, {
            method,
            headers: {
                "Content-Type": "application/json",
                Accept: "application/json",
            },
            body: body ? JSON.stringify(body) : null,
        });

        if (!res.ok) {
            const txt = await res.text();
            console.error("API error:", requestUrl, txt);
            if (!silent) {
                await showAlert(`API error:\n${requestUrl}\n${txt.slice(0, 300)}`, {
                    title: "API error",
                    tone: "danger",
                    eyebrow: "Request failed",
                    confirmText: "Close",
                });
            }
            throw new Error(txt);
        }
        return res.json();
    };
}
