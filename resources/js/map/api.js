export function createApi(showAlert) {
    return async function api(url, method = "GET", body = null, options = {}) {
        const silent = options.silent === true;
        const res = await fetch(url, {
            method,
            headers: {
                "Content-Type": "application/json",
                Accept: "application/json",
            },
            body: body ? JSON.stringify(body) : null,
        });

        if (!res.ok) {
            const txt = await res.text();
            console.error("API error:", url, txt);
            if (!silent) {
                await showAlert(`API error:\n${url}\n${txt.slice(0, 300)}`, {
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
