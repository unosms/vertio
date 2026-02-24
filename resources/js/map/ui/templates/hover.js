import { escapeHtml } from "../../utils.js";

export function renderHoverTemplate(title, rows = []) {
    const body = (rows || [])
        .map((row) => `<div><b>${escapeHtml(row.label)}:</b> ${escapeHtml(row.value)}</div>`)
        .join("");
    return `<div><div><b>${escapeHtml(title || "")}</b></div>${body}</div>`;
}

