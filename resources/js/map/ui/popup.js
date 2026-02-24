import { escapeHtml } from "../utils.js";

export function renderSimplePopupRows(rows = []) {
    return (rows || [])
        .map(({ label, value }) => `<div><b>${escapeHtml(label)}:</b> ${escapeHtml(value)}</div>`)
        .join("");
}

