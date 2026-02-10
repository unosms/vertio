function trimTrailingSlash(value) {
    return value.replace(/\/+$/, "");
}

function isAbsoluteUrl(url) {
    return /^[a-z][a-z\d+\-.]*:/i.test(url) || url.startsWith("//");
}

function readConfiguredAppBaseUrl() {
    if (typeof document !== "undefined") {
        const bodyValue = document.body?.dataset?.appBaseUrl;
        if (bodyValue) {
            return bodyValue;
        }

        const metaValue = document
            .querySelector('meta[name="app-base-url"]')
            ?.getAttribute("content");
        if (metaValue) {
            return metaValue;
        }
    }

    if (typeof window !== "undefined") {
        const globalValue = window.__APP_BASE_URL__;
        if (typeof globalValue === "string" && globalValue) {
            return globalValue;
        }
    }

    return "";
}

export function resolveAppUrl(url) {
    if (typeof url !== "string" || !url.length) {
        return url;
    }
    if (!url.startsWith("/") || isAbsoluteUrl(url)) {
        return url;
    }

    const baseUrl = readConfiguredAppBaseUrl();
    if (!baseUrl || baseUrl === "/") {
        return url;
    }

    return `${trimTrailingSlash(baseUrl)}/${url.replace(/^\/+/, "")}`;
}
