function escapeWith(escapeHtml, value) {
    if (typeof escapeHtml === "function") {
        return escapeHtml(value);
    }
    return String(value ?? "");
}

function endpointLabel(endpoint = {}) {
    const type = String(endpoint?.type || "").trim().toUpperCase();
    const id = Number(endpoint?.id);
    const ref = String(endpoint?.ref_type || endpoint?.refType || "")
        .trim()
        .toUpperCase();
    if (!type || !Number.isFinite(id) || id <= 0) {
        return "Unknown endpoint";
    }
    if (type === "PORT") {
        return ref ? `${ref} #${id}` : `PORT #${id}`;
    }
    return `${type} #${id}`;
}

export function renderTraceSteps(payload = {}, options = {}) {
    const escapeHtml = options.escapeHtml;
    const steps = Array.isArray(payload?.steps) ? payload.steps : [];
    if (!steps.length) {
        return '<div class="small">No trace path found from this endpoint.</div>';
    }

    const rows = steps
        .map((step, index) => {
            const fromLabel = endpointLabel(step?.from);
            const toLabel = endpointLabel(step?.to);
            const connType = String(step?.connection_type || "PATCH")
                .trim()
                .toUpperCase();
            const boxId = Number(step?.box_id);
            const boxText =
                Number.isFinite(boxId) && boxId > 0 ? `Box #${boxId}` : "-";
            const notes = String(step?.notes || "").trim();
            const notesHtml = notes
                ? `<div class="small">${escapeWith(escapeHtml, notes)}</div>`
                : "";
            return `
              <div class="connectivity-trace__row">
                <div class="connectivity-trace__index">${index + 1}</div>
                <div class="connectivity-trace__body">
                  <div class="connectivity-trace__line">
                    <span>${escapeWith(escapeHtml, fromLabel)}</span>
                    <span class="chip chip--muted">${escapeWith(
                        escapeHtml,
                        connType,
                    )}</span>
                    <span>${escapeWith(escapeHtml, toLabel)}</span>
                  </div>
                  <div class="small">Container: ${escapeWith(
                      escapeHtml,
                      boxText,
                  )}</div>
                  ${notesHtml}
                </div>
              </div>
            `;
        })
        .join("");

    return `<div class="connectivity-trace">${rows}</div>`;
}

