export function escapeHtml(value) {
    return String(value ?? "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#39;");
}

export function buildMetaLine(parts) {
    const cleaned = (parts || []).filter((part) => part);
    if (!cleaned.length) {
        return "";
    }
    return `<div class="small">${cleaned
        .map((part) => escapeHtml(part))
        .join(" / ")}</div>`;
}
