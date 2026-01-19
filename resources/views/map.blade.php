<!doctype html>
<html>
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Fiber Map</title>

  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600&family=Work+Sans:wght@400;500;600&display=swap" rel="stylesheet" />
  <link href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css" rel="stylesheet" />
  @vite(['resources/js/map.js'])
  <style>
    :root {
      --bg: #f6f1e8;
      --panel-bg: #fffaf2;
      --card-bg: #ffffff;
      --text: #1f2937;
      --muted: #6b7280;
      --border: #e6dccb;
      --accent: #f97316;
      --accent-2: #0ea5a4;
      --shadow: 0 18px 40px rgba(15, 23, 42, 0.12);
    }

    * { box-sizing: border-box; }
    html, body { height:100%; margin:0; }
    body {
      font-family: "Work Sans", sans-serif;
      background: var(--bg);
      color: var(--text);
    }

    #app {
      height: 100dvh;
      display: flex;
      background: radial-gradient(circle at top left, #fff2d7 0%, rgba(255, 242, 215, 0.4) 35%, transparent 60%);
    }
    #map { flex:1; min-width: 0; }
    .sidebar {
      width: 64px;
      background: #ffffff;
      border-right: 1px solid var(--border);
      display: flex;
      flex-direction: column;
      gap: 12px;
      padding: 12px 8px;
      align-items: center;
      box-shadow: 0 10px 24px rgba(15, 23, 42, 0.08);
    }
    .sidebar__section {
      display: flex;
      flex-direction: column;
      gap: 8px;
      align-items: center;
      width: 100%;
    }
    .sidebar__section--bottom { margin-top: auto; }
    .sidebar__divider {
      width: 28px;
      height: 1px;
      background: var(--border);
      border-radius: 999px;
      margin: 4px 0;
    }
    .sidebar__btn {
      width: 44px;
      height: 44px;
      border-radius: 12px;
      border: 1px solid transparent;
      background: #fff;
      color: #4b5563;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      position: relative;
      transition: border-color 120ms ease, background 120ms ease, color 120ms ease;
    }
    .sidebar__btn:hover {
      border-color: rgba(249, 115, 22, 0.3);
      background: rgba(249, 115, 22, 0.08);
      color: #9a3412;
    }
    .sidebar__btn--active {
      border-color: rgba(249, 115, 22, 0.45);
      background: rgba(249, 115, 22, 0.15);
      color: #9a3412;
    }
    .sidebar__btn--active::before {
      content: "";
      position: absolute;
      left: -8px;
      width: 4px;
      height: 24px;
      background: var(--accent);
      border-radius: 999px;
    }
    .sidebar__btn:focus-visible {
      outline: 2px solid rgba(14, 165, 164, 0.6);
      outline-offset: 2px;
    }
    .sidebar__btn[data-tooltip]:hover::after {
      content: attr(data-tooltip);
      position: absolute;
      left: 54px;
      top: 50%;
      transform: translateY(-50%);
      background: #111827;
      color: #fff;
      font-size: 11px;
      padding: 6px 8px;
      border-radius: 6px;
      white-space: nowrap;
      z-index: 20;
    }
    .sidebar__icon {
      width: 20px;
      height: 20px;
      stroke: currentColor;
      stroke-width: 1.8;
      fill: none;
      stroke-linecap: round;
      stroke-linejoin: round;
    }
    .panel {
      width: 360px;
      border-left: 1px solid var(--border);
      padding: 16px 18px 20px;
      background: linear-gradient(180deg, var(--panel-bg), #fff);
      overflow-y: auto;
      box-shadow: var(--shadow);
    }
    .panel-inner {
      display: flex;
      flex-direction: column;
      gap: 18px;
      min-height: 100%;
      animation: panelFade 320ms ease-out;
    }
    .panel-header {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 12px;
    }
    .panel-meta {
      display: flex;
      flex-direction: column;
      align-items: flex-end;
      gap: 6px;
    }
    .panel-meta__label {
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      color: var(--muted);
    }
    .panel-meta__value {
      font-size: 13px;
      font-weight: 600;
      padding: 6px 10px;
      border-radius: 999px;
      background: rgba(14, 165, 164, 0.1);
      color: #0f766e;
      border: 1px solid rgba(14, 165, 164, 0.2);
    }
    .panel-clear {
      align-self: flex-end;
    }
    .brand-title {
      font-family: "Space Grotesk", sans-serif;
      font-size: 20px;
      font-weight: 600;
      letter-spacing: 0.2px;
    }
    .brand-sub { font-size: 12px; color: var(--muted); }
    .chip-row { display: flex; gap: 8px; flex-wrap: wrap; }
    .chip {
      font-size: 11px;
      padding: 6px 10px;
      border-radius: 999px;
      background: rgba(249, 115, 22, 0.12);
      color: #9a3412;
      border: 1px solid rgba(249, 115, 22, 0.2);
    }
    .panel-content {
      display: flex;
      flex-direction: column;
      gap: 16px;
    }
    .panel-view {
      opacity: 0;
      transform: translateY(6px);
      max-height: 0;
      overflow: hidden;
      pointer-events: none;
      transition: opacity 160ms ease, transform 160ms ease;
    }
    .panel-view.is-active {
      opacity: 1;
      transform: translateY(0);
      max-height: 2000px;
      pointer-events: auto;
    }

    .panel-section { display: flex; flex-direction: column; gap: 10px; }
    .section-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
    }
    h3 {
      margin: 0;
      font-family: "Space Grotesk", sans-serif;
      font-size: 14px;
      letter-spacing: 0.4px;
      text-transform: uppercase;
    }

    .tool-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 10px;
    }
    .tool-btn {
      border: 1px solid var(--border);
      background: #fff;
      padding: 10px 12px;
      border-radius: 12px;
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
      transition: transform 120ms ease, border-color 120ms ease, box-shadow 120ms ease;
    }
    .tool-btn:hover { transform: translateY(-1px); border-color: var(--accent); box-shadow: 0 10px 18px rgba(249, 115, 22, 0.2); }
    .tool-btn.is-active {
      border-color: var(--accent);
      background: rgba(249, 115, 22, 0.1);
      color: #9a3412;
    }

    .card {
      background: var(--card-bg);
      border: 1px solid var(--border);
      border-radius: 14px;
      padding: 12px;
      box-shadow: 0 10px 18px rgba(15, 23, 42, 0.06);
    }

    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      width: 100%;
      margin: 6px 0;
      padding: 10px 12px;
      border: 1px solid var(--accent);
      background: var(--accent);
      color: #fff;
      border-radius: 10px;
      font-weight: 600;
      cursor: pointer;
      transition: transform 120ms ease, box-shadow 120ms ease;
    }
    .btn:hover { transform: translateY(-1px); box-shadow: 0 12px 16px rgba(249, 115, 22, 0.28); }
    .btn.btn-danger {
      border-color: #ef4444;
      background: #ef4444;
      color: #fff;
    }
    .btn.btn-danger:hover { box-shadow: 0 12px 16px rgba(239, 68, 68, 0.28); }
    .btn.btn-ghost {
      width: auto;
      margin: 0;
      background: transparent;
      color: var(--text);
      border-color: var(--border);
      box-shadow: none;
    }
    .btn.btn-ghost:hover { border-color: var(--accent); color: #9a3412; }
    .btn-inline {
      width: auto;
      padding: 6px 10px;
      margin: 0;
      background: #fff;
      color: var(--text);
      border-color: var(--border);
      box-shadow: none;
    }
    .btn-inline:hover {
      border-color: var(--accent);
      color: #9a3412;
      box-shadow: none;
    }
    .btn-inline.btn-danger {
      border-color: rgba(239, 68, 68, 0.35);
      color: #b91c1c;
      background: #fff;
    }
    .btn-inline.btn-danger:hover {
      border-color: #ef4444;
      color: #b91c1c;
      background: rgba(239, 68, 68, 0.08);
    }

    .small { font-size:12px; color:var(--muted); }
    .map-toggle {
      position: absolute;
      top: 16px;
      left: 16px;
      z-index: 10;
      padding: 8px 12px;
      border-radius: 999px;
      border: 1px solid var(--border);
      background: #fff;
      font-size: 12px;
      font-weight: 600;
      cursor: pointer;
      box-shadow: 0 10px 18px rgba(15, 23, 42, 0.1);
    }
    .map-toggle:hover { border-color: var(--accent); color: #9a3412; }
    .maplibregl-ctrl-group {
      border-radius: 12px;
      overflow: hidden;
      border: 1px solid var(--border);
      box-shadow: 0 12px 18px rgba(15, 23, 42, 0.14);
    }
    .maplibregl-ctrl-group button {
      width: 32px;
      height: 32px;
    }
    input,
    select {
      width:100%;
      padding:8px 10px;
      margin:6px 0;
      border-radius: 8px;
      border: 1px solid var(--border);
      background: #fff;
      font-family: inherit;
    }
    input:focus,
    select:focus {
      outline: none;
      border-color: var(--accent-2);
      box-shadow: 0 0 0 3px rgba(14, 165, 164, 0.2);
    }
    .panel-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      margin-bottom: 10px;
    }
    .panel-row__label {
      font-size: 12px;
      color: var(--muted);
    }
    .layer-list {
      display: grid;
      gap: 8px;
    }
    .layer-toggle {
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 13px;
      color: #374151;
    }
    .section-title { margin: 10px 0 6px; font-size: 14px; }
    .odf-item { display:flex; align-items:center; justify-content:space-between; padding:6px; border:1px solid var(--border); border-radius:8px; margin:6px 0; background: #fff; }
    .odf-grid { display:grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap:10px 8px; }
    .odf-tray { margin: 8px 0 12px; }
    .odf-tray-title { font-size:12px; color:#374151; margin-bottom:6px; }
    .panel-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin: 6px 0 10px;
    }
    .panel-actions--mini { margin: 6px 0 8px; }
    .asset-form { margin: 12px 0 16px; }
    .asset-form.is-open { animation: form-pop 180ms ease; }
    .form-card {
      background: #ffffff;
      border: 1px solid var(--border);
      border-radius: 16px;
      padding: 14px;
      box-shadow: 0 14px 26px rgba(15, 23, 42, 0.08);
    }
    .form-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      margin-bottom: 12px;
    }
    .form-title {
      font-family: "Space Grotesk", sans-serif;
      font-size: 13px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      margin: 0;
    }
    .form-subtitle { font-size: 12px; color: var(--muted); }
    .form-chip {
      font-size: 10px;
      letter-spacing: 0.4px;
      text-transform: uppercase;
      padding: 4px 8px;
      border-radius: 999px;
      background: rgba(249, 115, 22, 0.12);
      color: #9a3412;
      border: 1px solid rgba(249, 115, 22, 0.25);
    }
    .form-body {
      display: flex;
      flex-direction: column;
      gap: 10px;
    }
    .form-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 10px;
    }
    .form-field {
      display: flex;
      flex-direction: column;
      gap: 6px;
    }
    .form-label {
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      color: #6b7280;
    }
    .form-required { color: #f97316; margin-left: 4px; }
    .form-hint { font-size: 11px; color: #94a3b8; }
    .form-error {
      font-size: 11px;
      color: #b91c1c;
      display: none;
    }
    .form-error.is-visible { display: block; }
    .form-actions {
      display: flex;
      gap: 8px;
      margin-top: 4px;
    }
    .form-actions .btn { width: auto; flex: 1; margin: 0; }
    .form-actions .btn.btn-ghost { flex: 0; }
    .form-field input,
    .form-field select {
      margin: 0;
    }
    #details { position: relative; }
    .port-wires {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      pointer-events: none;
      z-index: 1;
    }
    .port-wire {
      stroke: #0ea5a4;
      stroke-width: 2.2;
      fill: none;
      opacity: 0.7;
      stroke-linecap: round;
      transition: opacity 120ms ease, stroke-width 120ms ease, stroke 120ms ease;
    }
    .port-wires.is-focus .port-wire { opacity: 0.18; stroke-width: 1.6; }
    .port-wires.is-focus .port-wire.is-highlight {
      opacity: 1;
      stroke-width: 3.4;
      stroke: #0f766e;
    }
    .port-wire-label {
      font-size: 10px;
      fill: #0f172a;
      stroke: #ffffff;
      stroke-width: 3;
      paint-order: stroke;
      text-anchor: middle;
      opacity: 0;
      transition: opacity 120ms ease;
    }
    .port-wire-label.is-visible { opacity: 1; }
    .odf-port { position: relative; z-index: 2; }
    .port {
      width: 34px;
      height: 34px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      border-radius: 10px;
      border: 1px solid #cbd5f5;
      background: #f8fafc;
      font-weight: 600;
      font-size: 11px;
      color: #0f172a;
      box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.5);
    }
    .port::before {
      content: "";
      position: absolute;
      width: 16px;
      height: 16px;
      border-radius: 50%;
      border: 2px solid #94a3b8;
      background: rgba(15, 23, 42, 0.35);
    }
    .port--odf {
      background: linear-gradient(145deg, #0f172a, #1f2937);
      border-color: #334155;
      color: #f8fafc;
    }
    .port--odf::before {
      background: #0b1220;
      border-color: #38bdf8;
      box-shadow: inset 0 0 6px rgba(14, 165, 164, 0.4);
    }
    .port--odf::after {
      content: "";
      position: absolute;
      bottom: -2px;
      width: 14px;
      height: 4px;
      border-radius: 0 0 6px 6px;
      background: #1f2937;
      border: 1px solid #334155;
      border-top: none;
    }
    .port--olt {
      border-radius: 50%;
      background: radial-gradient(circle at 30% 30%, #e2e8f0, #94a3b8);
      border-color: #64748b;
      color: #0f172a;
    }
    .port--olt::before {
      border-color: #22c55e;
      background: #0f172a;
      box-shadow: 0 0 6px rgba(34, 197, 94, 0.5);
    }
    .port--olt::after {
      content: "";
      position: absolute;
      top: 6px;
      right: 6px;
      width: 6px;
      height: 6px;
      border-radius: 50%;
      background: #22c55e;
      box-shadow: 0 0 6px rgba(34, 197, 94, 0.65);
    }
    .port--splitter {
      background: linear-gradient(145deg, #1e293b, #334155);
      border-color: #475569;
      color: #f8fafc;
    }
    .port--splitter::before {
      background: #0b1220;
      border-color: #f59e0b;
      box-shadow: inset 0 0 6px rgba(245, 158, 11, 0.35);
    }
    .port-num {
      position: relative;
      z-index: 2;
      pointer-events: none;
      user-select: none;
    }
    .odf-port.traceable { cursor:pointer; }
    .odf-port.traceable:hover { box-shadow: 0 0 0 2px rgba(249, 115, 22, 0.35); }
    .odf-port[draggable="true"] { cursor: grab; }
    .odf-port.port-dragging { opacity: 0.6; border-style: dashed; }
    .odf-port.port-drop-target { border-color: var(--accent-2); box-shadow: 0 0 0 2px rgba(14, 165, 164, 0.2); }
    body.port-drag-active .odf-port { transition: border-color 120ms ease, box-shadow 120ms ease; }
    .odf-port.free { box-shadow: 0 0 0 2px rgba(14, 165, 164, 0.25); }
    .odf-port.used { box-shadow: 0 0 0 2px rgba(239, 68, 68, 0.25); }
    .odf-port.reserved { box-shadow: 0 0 0 2px rgba(234, 179, 8, 0.25); }
    .odf-port.port-connected { box-shadow: 0 0 0 2px rgba(14, 165, 164, 0.5); }
    .panel-frame,
    .board-frame {
      border-radius: 14px;
      border: 1px solid #cbd5f5;
      background: linear-gradient(180deg, #f8fafc, #e2e8f0);
      padding: 8px;
      position: relative;
      box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.08);
    }
    .board-frame {
      background: linear-gradient(180deg, #0f172a, #1e293b);
      border-color: #334155;
    }
    .panel-strip {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      padding: 6px 10px;
      border-radius: 10px;
      background: linear-gradient(90deg, #111827, #374151);
      color: #e5e7eb;
      font-size: 11px;
      letter-spacing: 0.3px;
      margin-bottom: 8px;
    }
    .panel-strip--board {
      background: linear-gradient(90deg, #0f172a, #1f2937);
      color: #cbd5f5;
    }
    .panel-strip__title {
      font-weight: 600;
      text-transform: uppercase;
    }
    .panel-strip__meta {
      font-size: 10px;
      opacity: 0.75;
    }
    .panel-face {
      border-radius: 12px;
      background: linear-gradient(180deg, #ffffff, #f1f5f9);
      border: 1px solid #cbd5f5;
      padding: 10px;
      position: relative;
    }
    .panel-face--board {
      background: linear-gradient(180deg, #111827, #1f2937);
      border-color: #334155;
    }
    .panel-face__label {
      position: absolute;
      top: 8px;
      left: 10px;
      font-size: 10px;
      letter-spacing: 0.4px;
      text-transform: uppercase;
      color: #6b7280;
    }
    .panel-face--board .panel-face__label {
      color: #94a3b8;
    }
    .panel-ports {
      margin-top: 18px;
    }
    .panel-search {
      position: relative;
      padding: 10px 16px 6px;
      border-bottom: 1px solid #e2e8f0;
      background: #f8fafc;
    }
    .panel-search__field {
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .panel-search__field input {
      flex: 1;
      height: 36px;
      border-radius: 10px;
      border: 1px solid #e2e8f0;
      padding: 0 12px;
      font-size: 12px;
      color: #0f172a;
      background: #ffffff;
    }
    .panel-search__results {
      position: absolute;
      top: calc(100% - 4px);
      left: 16px;
      right: 16px;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      box-shadow: 0 18px 36px rgba(15, 23, 42, 0.18);
      padding: 6px;
      display: none;
      z-index: 40;
      max-height: 260px;
      overflow: auto;
    }
    .panel-search__results.is-open { display: block; }
    .panel-search__item {
      width: 100%;
      border: 0;
      background: transparent;
      text-align: left;
      padding: 8px 10px;
      border-radius: 10px;
      cursor: pointer;
      font-size: 12px;
      color: #0f172a;
    }
    .panel-search__item:hover { background: #f1f5f9; }
    .panel-search__item small { display: block; color: #64748b; font-size: 10px; }
    .panel-search__empty {
      padding: 8px 10px;
      font-size: 12px;
      color: #64748b;
    }
    .maplibregl-popup.hover-popup { pointer-events: none; }
    .maplibregl-popup.hover-popup .maplibregl-popup-content {
      background: linear-gradient(160deg, #ffffff, #f8fafc);
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      padding: 10px 12px;
      box-shadow: 0 16px 32px rgba(15, 23, 42, 0.18);
      color: #0f172a;
      min-width: 180px;
    }
    .maplibregl-popup.hover-popup .maplibregl-popup-tip {
      border-top-color: #0f172a;
      border-bottom-color: #0f172a;
    }
    .hover-card {
      border-left: 3px solid #94a3b8;
      padding-left: 10px;
    }
    .hover-card__eyebrow {
      font-size: 10px;
      letter-spacing: 0.6px;
      text-transform: uppercase;
      color: #64748b;
    }
    .hover-card__title {
      font-size: 13px;
      font-weight: 600;
      margin: 2px 0 6px;
    }
    .hover-card__rows {
      display: grid;
      gap: 4px;
      font-size: 11px;
    }
    .hover-card__row {
      display: flex;
      justify-content: space-between;
      gap: 12px;
      color: #475569;
    }
    .hover-card__row span:first-child { color: #64748b; }
    .hover-card--site { border-color: #f97316; }
    .hover-card--manhole { border-color: #0ea5a4; }
    .hover-card--tower { border-color: #84cc16; }
    .hover-card--building { border-color: #2563eb; }
    .hover-card--cable { border-color: #475569; }
    body.modal-open { overflow: hidden; }
    .action-modal {
      position: fixed;
      inset: 0;
      z-index: 80;
      display: none;
    }
    .action-modal.is-open { display: block; }
    .action-modal__backdrop {
      position: absolute;
      inset: 0;
      background: rgba(15, 23, 42, 0.55);
      backdrop-filter: blur(6px);
    }
    .action-modal__panel {
      position: relative;
      width: min(420px, calc(100% - 32px));
      margin: 18vh auto;
      border-radius: 18px;
      border: 1px solid #e2e8f0;
      background: linear-gradient(160deg, #ffffff, #f8fafc);
      box-shadow: 0 26px 70px rgba(15, 23, 42, 0.3);
      padding: 18px 20px;
      display: flex;
      flex-direction: column;
      gap: 12px;
    }
    .action-modal__head {
      display: flex;
      align-items: center;
      gap: 12px;
    }
    .action-modal__icon {
      width: 40px;
      height: 40px;
      border-radius: 14px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 18px;
      font-weight: 600;
      color: #0f766e;
      background: rgba(14, 165, 164, 0.14);
    }
    .action-modal__icon::before { content: "?"; }
    .action-modal__eyebrow {
      font-size: 10px;
      letter-spacing: 0.5px;
      text-transform: uppercase;
      color: #64748b;
    }
    .action-modal__title {
      margin: 2px 0 0;
      font-size: 16px;
      font-weight: 600;
      color: #0f172a;
    }
    .action-modal__message {
      font-size: 13px;
      color: #475569;
      margin: 0;
      line-height: 1.45;
    }
    .action-modal__field {
      display: flex;
      flex-direction: column;
      gap: 6px;
    }
    .action-modal__actions {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 10px;
      margin-top: 6px;
    }
    .action-modal__actions .btn { margin: 0; width: 100%; }
    .action-modal--single .action-modal__actions {
      grid-template-columns: minmax(0, 1fr);
    }
    .action-modal--danger .action-modal__icon {
      color: #b91c1c;
      background: rgba(239, 68, 68, 0.14);
    }
    .action-modal--danger .action-modal__icon::before { content: "!"; }
    .action-modal--danger .action-modal__eyebrow { color: #b91c1c; }
    .action-modal--danger .action-modal__title { color: #7f1d1d; }
    .action-modal--info .action-modal__icon::before { content: "?"; }
    .action-modal--info .action-modal__icon {
      color: #0f766e;
      background: rgba(14, 165, 164, 0.14);
    }
    .action-modal.is-open .action-modal__panel { animation: action-pop 180ms ease; }
    .action-modal.is-open .action-modal__backdrop { animation: action-fade 180ms ease; }
    .cabinet-modal {
      position: fixed;
      inset: 0;
      z-index: 60;
      display: none;
    }
    .cabinet-modal.is-open { display: block; }
    .cabinet-modal__backdrop {
      position: absolute;
      inset: 0;
      background: rgba(15, 23, 42, 0.5);
      backdrop-filter: blur(4px);
    }
    .cabinet-modal__panel {
      position: relative;
      margin: 32px auto;
      width: min(1240px, calc(100% - 32px));
      max-height: calc(100vh - 64px);
      background: linear-gradient(180deg, #f8fafc, #e2e8f0);
      border-radius: 18px;
      border: 1px solid #cbd5f5;
      box-shadow: 0 30px 90px rgba(15, 23, 42, 0.35);
      display: flex;
      flex-direction: column;
      overflow: hidden;
    }
    .cabinet-modal__header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      padding: 16px 20px;
      background: linear-gradient(90deg, #0f172a, #1e293b);
      color: #f8fafc;
    }
    .cabinet-modal__eyebrow {
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      color: #94a3b8;
    }
    .cabinet-modal__title {
      margin: 2px 0 0;
      font-size: 18px;
      font-weight: 600;
      letter-spacing: 0.3px;
    }
    .cabinet-modal__actions {
      display: flex;
      gap: 8px;
    }
    .cabinet-modal__meta {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      padding: 12px 20px;
      background: rgba(248, 250, 252, 0.8);
      border-bottom: 1px solid #e2e8f0;
      font-size: 12px;
      color: #475569;
    }
    .cabinet-meta__item {
      padding: 4px 10px;
      border-radius: 999px;
      background: #f1f5f9;
      border: 1px solid #e2e8f0;
    }
    .cabinet-modal__body {
      padding: 18px 20px 22px;
      overflow: auto;
    }
    #cabinet-content { position: relative; }
    .cabinet-hint {
      font-size: 12px;
      color: #475569;
      background: #f8fafc;
      border: 1px dashed #cbd5f5;
      border-radius: 10px;
      padding: 8px 12px;
      margin-bottom: 14px;
    }
    .cabinet-grid {
      display: grid;
      grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
      gap: 16px;
    }
    .cabinet-section {
      display: flex;
      flex-direction: column;
      gap: 12px;
      padding: 12px;
      border-radius: 14px;
      border: 1px solid #e2e8f0;
      background: rgba(255, 255, 255, 0.7);
      box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.04);
    }
    .cabinet-section--olt {
      background: rgba(15, 23, 42, 0.04);
    }
    .cabinet-section__head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }
    .cabinet-section__head h3 {
      margin: 0;
      font-size: 14px;
      color: #0f172a;
      letter-spacing: 0.3px;
    }
    .cabinet-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 12px;
      box-shadow: 0 12px 24px rgba(15, 23, 42, 0.08);
    }
    .cabinet-card--olt {
      background: linear-gradient(180deg, #ffffff, #f8fafc);
    }
    .cabinet-card__head {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 12px;
      margin-bottom: 10px;
    }
    .cabinet-card__title {
      font-size: 14px;
      font-weight: 600;
      color: #0f172a;
      margin-bottom: 4px;
    }
    .cabinet-card__stats {
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      color: #64748b;
      padding: 4px 10px;
      border-radius: 999px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      white-space: nowrap;
    }
    .cabinet-card__body {
      display: flex;
      flex-direction: column;
      gap: 10px;
    }
    .cabinet-modal.is-open .cabinet-modal__panel {
      animation: cabinet-pop 180ms ease;
    }
    .cabinet-modal.is-open .cabinet-modal__backdrop {
      animation: cabinet-fade 180ms ease;
    }
    @keyframes cabinet-pop {
      from { transform: translateY(10px) scale(0.98); opacity: 0; }
      to { transform: translateY(0) scale(1); opacity: 1; }
    }
    @keyframes cabinet-fade {
      from { opacity: 0; }
      to { opacity: 1; }
    }
    @keyframes action-pop {
      from { transform: translateY(12px) scale(0.98); opacity: 0; }
      to { transform: translateY(0) scale(1); opacity: 1; }
    }
    @keyframes action-fade {
      from { opacity: 0; }
      to { opacity: 1; }
    }
    @keyframes form-pop {
      from { opacity: 0; transform: translateY(8px); }
      to { opacity: 1; transform: translateY(0); }
    }
    @media (max-width: 980px) {
      .cabinet-grid { grid-template-columns: 1fr; }
      .cabinet-modal__panel {
        margin: 16px auto;
        max-height: calc(100vh - 32px);
        width: min(100%, calc(100% - 24px));
      }
    }
    @media (max-width: 520px) {
      .form-grid { grid-template-columns: 1fr; }
    }
    .odf-meta { display:flex; gap:8px; flex-wrap:wrap; font-size:12px; color:var(--muted); }
    .row { display:flex; gap:8px; }
    .row input { margin:6px 0; flex:1; }
    .closure-item { border:1px solid var(--border); border-radius:8px; padding:8px; margin:8px 0; background: #fff; }
    .closure-actions { display:flex; gap:6px; flex-wrap:wrap; margin:6px 0; }
    .splitter-item { border:1px dashed var(--border); border-radius:8px; padding:8px; margin:8px 0; background: #fff; }
    .splitter-title { font-size:12px; color:#374151; margin-bottom:6px; }
    .trace-list { margin:6px 0 10px 18px; padding:0; }
    .trace-item { margin:4px 0; font-size:12px; color:#111827; }
    .trace-link {
      background: none;
      border: 0;
      padding: 0;
      font-size: 12px;
      color: #111827;
      text-align: left;
      cursor: pointer;
    }
    .trace-link:hover { color: #f97316; }
    #trace { margin-top: 10px; }

    .help-list {
      margin: 0;
      padding-left: 16px;
      color: var(--muted);
      font-size: 12px;
      display: grid;
      gap: 6px;
    }

    @media (max-width: 960px) {
      #app { flex-direction: column; }
      #map { height: 55vh; order: 1; }
      .sidebar {
        width: 100%;
        height: 64px;
        flex-direction: row;
        border-right: 0;
        border-top: 1px solid var(--border);
        padding: 8px 12px;
        order: 2;
        box-shadow: 0 -8px 20px rgba(15, 23, 42, 0.08);
      }
      .sidebar__section {
        flex-direction: row;
        gap: 6px;
        justify-content: center;
      }
      .sidebar__section--bottom { margin-top: 0; }
      .sidebar__divider { display: none; }
      .sidebar__btn[data-tooltip]:hover::after {
        left: 50%;
        top: -6px;
        transform: translate(-50%, -100%);
      }
      .panel {
        width: 100%;
        height: 45vh;
        border-left: 0;
        border-top: 1px solid var(--border);
        box-shadow: 0 -14px 30px rgba(15, 23, 42, 0.12);
        order: 3;
      }
    }

    @media (max-width: 640px) {
      .tool-grid { grid-template-columns: 1fr; }
      .odf-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    }

    @keyframes panelFade {
      from { opacity: 0; transform: translateY(6px); }
      to { opacity: 1; transform: translateY(0); }
    }

    @media (prefers-reduced-motion: reduce) {
      .panel-inner { animation: none; }
      .tool-btn, .btn { transition: none; }
    }
  </style>
</head>
<body>
  <div id="app" class="layout">
    <aside class="sidebar" aria-label="Primary tools">
      <div class="sidebar__section">
        <button class="sidebar__btn" data-sidebar-tool="layers" data-tooltip="Layers" aria-label="Layers" aria-pressed="false">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <rect x="3" y="4" width="18" height="4" rx="2"></rect>
            <rect x="3" y="10" width="18" height="4" rx="2"></rect>
            <rect x="3" y="16" width="18" height="4" rx="2"></rect>
          </svg>
        </button>
        <button class="sidebar__btn sidebar__btn--active" data-sidebar-tool="info" data-tooltip="Info" aria-label="Info" aria-pressed="true">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <circle cx="12" cy="12" r="9"></circle>
            <line x1="12" y1="10" x2="12" y2="16"></line>
            <circle cx="12" cy="7" r="1" fill="currentColor" stroke="none"></circle>
          </svg>
        </button>
        <button class="sidebar__btn" data-sidebar-tool="edit" data-tooltip="Add / Edit" aria-label="Add / Edit" aria-pressed="false">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M4 20l4.5-1 9-9-3.5-3.5-9 9L4 20z"></path>
            <line x1="13.5" y1="6.5" x2="17" y2="10"></line>
          </svg>
        </button>
        <button class="sidebar__btn" data-sidebar-tool="connect" data-tooltip="Connect / Splice" aria-label="Connect / Splice" aria-pressed="false">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M10 13a4 4 0 0 1 0-6l2-2a4 4 0 0 1 6 6l-1 1"></path>
            <path d="M14 11a4 4 0 0 1 0 6l-2 2a4 4 0 0 1-6-6l1-1"></path>
          </svg>
        </button>
        <button class="sidebar__btn" data-sidebar-tool="reports" data-tooltip="Reports" aria-label="Reports" aria-pressed="false">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <line x1="4" y1="20" x2="20" y2="20"></line>
            <rect x="6" y="11" width="3" height="9" rx="1"></rect>
            <rect x="11" y="7" width="3" height="13" rx="1"></rect>
            <rect x="16" y="4" width="3" height="16" rx="1"></rect>
          </svg>
        </button>
        <button class="sidebar__btn" data-sidebar-tool="settings" data-tooltip="Settings" aria-label="Settings" aria-pressed="false">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <circle cx="12" cy="12" r="3"></circle>
            <line x1="12" y1="2" x2="12" y2="5"></line>
            <line x1="12" y1="19" x2="12" y2="22"></line>
            <line x1="4.9" y1="4.9" x2="7" y2="7"></line>
            <line x1="17" y1="17" x2="19.1" y2="19.1"></line>
            <line x1="2" y1="12" x2="5" y2="12"></line>
            <line x1="19" y1="12" x2="22" y2="12"></line>
            <line x1="4.9" y1="19.1" x2="7" y2="17"></line>
            <line x1="17" y1="7" x2="19.1" y2="4.9"></line>
          </svg>
        </button>
      </div>
      <div class="sidebar__divider"></div>
      <div class="sidebar__section sidebar__section--bottom">
        <button class="sidebar__btn" data-action="zoom-in" data-tooltip="Zoom in" aria-label="Zoom in">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <circle cx="12" cy="12" r="8"></circle>
            <line x1="12" y1="8" x2="12" y2="16"></line>
            <line x1="8" y1="12" x2="16" y2="12"></line>
          </svg>
        </button>
        <button class="sidebar__btn" data-action="zoom-out" data-tooltip="Zoom out" aria-label="Zoom out">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <circle cx="12" cy="12" r="8"></circle>
            <line x1="8" y1="12" x2="16" y2="12"></line>
          </svg>
        </button>
      </div>
    </aside>
    <div id="map"></div>

    <aside class="panel">
      <div class="panel-inner">
        <header class="panel-header">
          <div>
            <div class="brand-title">Fiber Studio</div>
            <div class="brand-sub">Plan, connect, and trace the network</div>
          </div>
          <div class="panel-meta">
            <div class="panel-meta__label">Active Tool</div>
            <div id="panel-title" class="panel-meta__value">Info</div>
            <div id="tool-status" class="chip">Mode: None</div>
            <button class="btn btn-ghost panel-clear" id="tool-cancel">Clear</button>
          </div>
        </header>
        <div class="panel-search" id="map-search">
          <div class="panel-search__field">
            <input id="map-search-input" placeholder="Search location..." autocomplete="off" />
            <button class="btn btn-inline" id="map-search-btn" type="button">Search</button>
          </div>
          <div id="map-search-results" class="panel-search__results"></div>
        </div>

        <div class="panel-content">
          <section class="panel-view is-active" data-panel="info">
            <div class="section-head">
              <h3>Info</h3>
            </div>
            <div id="details" class="card">
              <div class="small">Click a site, manhole, tower, building, or cable to view details.</div>
            </div>
            <div class="card">
              <h4 class="section-title">Tips</h4>
              <ul class="help-list">
                <li>Draw cable: click start, click route points, then click end.</li>
                <li>Click ODF, OLT, or splitter ports to trace a path.</li>
                <li>Use Clear to exit the current tool.</li>
              </ul>
            </div>
          </section>

          <section class="panel-view" data-panel="layers">
            <div class="section-head">
              <h3>Layers</h3>
            </div>
            <div class="card">
              <div class="panel-row">
                <div class="panel-row__label">Basemap</div>
                <button class="btn btn-inline" id="basemap-toggle" type="button">Satellite</button>
              </div>
              <div class="layer-list">
                <label class="layer-toggle">
                  <input type="checkbox" id="layer-sites" checked />
                  Sites
                </label>
                <label class="layer-toggle">
                  <input type="checkbox" id="layer-manholes" checked />
                  Manholes
                </label>
                <label class="layer-toggle">
                  <input type="checkbox" id="layer-towers" checked />
                  Towers
                </label>
                <label class="layer-toggle">
                  <input type="checkbox" id="layer-buildings" checked />
                  Buildings
                </label>
                <label class="layer-toggle">
                  <input type="checkbox" id="layer-cables" checked />
                  Cables
                </label>
              </div>
            </div>
          </section>

          <section class="panel-view" data-panel="edit">
            <div class="section-head">
              <h3>Add / Edit</h3>
            </div>
            <div class="tool-grid">
              <button class="tool-btn panel-tool-btn" id="tool-site" data-tool="site">Add Site</button>
              <button class="tool-btn panel-tool-btn" id="tool-manhole" data-tool="manhole">Add Manhole</button>
              <button class="tool-btn panel-tool-btn" id="tool-tower" data-tool="tower">Add Tower</button>
              <button class="tool-btn panel-tool-btn" id="tool-building" data-tool="building">Add Building</button>
            </div>
            <div class="small">Pick a tool, then click the map.</div>
          </section>

          <section class="panel-view" data-panel="connect">
            <div class="section-head">
              <h3>Connect / Splice</h3>
            </div>
            <button class="tool-btn panel-tool-btn" id="tool-cable" data-tool="cable">Draw Cable</button>
            <button class="tool-btn panel-tool-btn" id="tool-connect-ports" data-tool="connect-ports">Connect Ports</button>
            <div class="small">Draw cable: click start, click route points, then click end.</div>
            <div class="small">Connect ports: select a port, then select another port.</div>
          </section>

          <section class="panel-view" id="panel-create">
            <div class="section-head">
              <h3>Create</h3>
            </div>
            <div id="form" class="card">
              <div class="small">Select a tool to start adding assets.</div>
            </div>
          </section>

          <section class="panel-view" data-panel="reports">
            <div class="section-head">
              <h3>Reports</h3>
            </div>
            <div class="card">
              <div class="small">Reports are coming soon.</div>
            </div>
          </section>

          <section class="panel-view" data-panel="settings">
            <div class="section-head">
              <h3>Settings</h3>
            </div>
            <div class="card">
              <div class="small">Settings are coming soon.</div>
            </div>
          </section>
        </div>
      </div>
    </aside>
    <div id="cabinet-modal" class="cabinet-modal" aria-hidden="true">
      <div class="cabinet-modal__backdrop" data-modal-close></div>
      <div class="cabinet-modal__panel" role="dialog" aria-modal="true" aria-labelledby="cabinet-title">
        <header class="cabinet-modal__header">
          <div>
            <div class="cabinet-modal__eyebrow">Site Cabinet View</div>
            <h2 class="cabinet-modal__title" id="cabinet-title">Site</h2>
          </div>
          <div class="cabinet-modal__actions">
            <button class="btn btn-ghost" type="button" data-modal-close>Close</button>
          </div>
        </header>
        <div class="cabinet-modal__meta" id="cabinet-meta"></div>
        <div class="cabinet-modal__body" id="cabinet-content"></div>
      </div>
    </div>
    <div id="action-modal" class="action-modal action-modal--info" aria-hidden="true">
      <div class="action-modal__backdrop" data-action-dismiss></div>
      <div class="action-modal__panel" role="dialog" aria-modal="true" aria-labelledby="action-modal-title">
        <div class="action-modal__head">
          <div class="action-modal__icon" aria-hidden="true"></div>
          <div>
            <div class="action-modal__eyebrow" id="action-modal-eyebrow">Action required</div>
            <h2 class="action-modal__title" id="action-modal-title">Confirm</h2>
          </div>
        </div>
        <p class="action-modal__message" id="action-modal-message"></p>
        <div class="action-modal__field" id="action-modal-field">
          <label class="form-label" id="action-modal-label" for="action-modal-input">Value</label>
          <input id="action-modal-input" />
          <div class="form-hint" id="action-modal-hint"></div>
          <div class="form-error" id="action-modal-error"></div>
        </div>
        <div class="action-modal__actions" id="action-modal-actions">
          <button class="btn btn-ghost" type="button" id="action-modal-cancel">Cancel</button>
          <button class="btn" type="button" id="action-modal-confirm">Confirm</button>
        </div>
      </div>
    </div>
  </div>
</body>
</html>
