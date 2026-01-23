<!doctype html>
<html>
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Fiber Map</title>

  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@500&family=IBM+Plex+Sans:wght@400;500;600&family=Sora:wght@500;600;700&display=swap" rel="stylesheet" />
  <link href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css" rel="stylesheet" />
  @vite(['resources/js/map/index.js'])
  <style>
    :root {
      --bg: #e7ebf0;
      --bg-2: #f6f8fb;
      --panel-bg: #fdfefe;
      --card-bg: #ffffff;
      --text: #0b1220;
      --muted: #516173;
      --border: #c7d2de;
      --accent: #f59e0b;
      --accent-2: #0f766e;
      --accent-3: #1e40af;
      --shadow: 0 26px 52px rgba(15, 23, 42, 0.14);
      --shadow-soft: 0 12px 24px rgba(15, 23, 42, 0.08);
      --radius: 16px;
      --rail-bg: #0b1118;
      --rail-border: rgba(148, 163, 184, 0.22);
      --surface: #f1f4f8;
      --surface-strong: #dbe3ec;
      --focus: rgba(15, 118, 110, 0.35);
      --font-body: "IBM Plex Sans", sans-serif;
      --font-heading: "Sora", sans-serif;
      --font-mono: "IBM Plex Mono", monospace;
    }

    * { box-sizing: border-box; }
    html, body { height:100%; margin:0; }
    body {
      font-family: var(--font-body);
      background:
        radial-gradient(circle at 12% 18%, rgba(15, 118, 110, 0.1), transparent 44%),
        radial-gradient(circle at 88% 12%, rgba(245, 158, 11, 0.12), transparent 46%),
        linear-gradient(180deg, #f9fbfd 0%, #e8edf2 100%);
      color: var(--text);
      position: relative;
      -webkit-font-smoothing: antialiased;
      text-rendering: optimizeLegibility;
    }
    body::before {
      content: "";
      position: fixed;
      inset: 0;
      background-image:
        linear-gradient(rgba(15, 23, 42, 0.04) 1px, transparent 1px),
        linear-gradient(90deg, rgba(15, 23, 42, 0.04) 1px, transparent 1px);
      background-size: 30px 30px;
      opacity: 0.22;
      pointer-events: none;
      z-index: 0;
    }

    #app {
      height: 100dvh;
      display: grid;
      grid-template-columns: 92px minmax(0, 1fr) minmax(380px, 520px);
      grid-template-areas: "rail map panel";
      background: transparent;
      position: relative;
      z-index: 1;
    }
    #map {
      grid-area: map;
      min-width: 0;
      position: relative;
      border-left: 1px solid rgba(15, 23, 42, 0.06);
      border-right: 1px solid rgba(15, 23, 42, 0.06);
      box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.04);
    }
    body.simple-mode #app {
      grid-template-columns: minmax(0, 1fr) minmax(360px, 520px);
      grid-template-areas: "map panel";
    }
    body.simple-mode .sidebar {
      display: none;
    }
    body.simple-mode #map {
      border-left: none;
    }
    .simple-tools {
      position: absolute;
      left: 24px;
      bottom: 24px;
      display: none;
      flex-direction: column;
      gap: 12px;
      z-index: 6;
      padding: 12px;
      border-radius: 22px;
      background: rgba(15, 23, 42, 0.85);
      border: 1px solid rgba(148, 163, 184, 0.24);
      box-shadow: 0 20px 40px rgba(15, 23, 42, 0.35);
      backdrop-filter: blur(8px);
    }
    body.simple-mode .simple-tools {
      display: flex;
    }
    body.cabinet-standalone .simple-tools {
      display: none;
    }
    .simple-tools__group {
      position: relative;
      display: flex;
      flex-direction: column;
      gap: 10px;
    }
    .simple-tools__divider {
      width: 100%;
      height: 1px;
      background: rgba(148, 163, 184, 0.2);
      border-radius: 999px;
    }
    .simple-fab {
      width: 46px;
      height: 46px;
      border-radius: 14px;
      border: 1px solid rgba(148, 163, 184, 0.3);
      background: rgba(15, 23, 42, 0.6);
      color: #e2e8f0;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-weight: 700;
      font-size: 12px;
      letter-spacing: 0.4px;
      text-transform: uppercase;
      box-shadow: 0 10px 18px rgba(15, 23, 42, 0.28);
      cursor: pointer;
      transition: transform 160ms ease, border-color 160ms ease, box-shadow 160ms ease, color 160ms ease;
    }
    .simple-fab svg {
      width: 22px;
      height: 22px;
      stroke: currentColor;
      fill: none;
      stroke-width: 1.8;
      stroke-linecap: round;
      stroke-linejoin: round;
    }
    .simple-fab:hover {
      transform: translateY(-1px);
      border-color: rgba(245, 158, 11, 0.7);
      color: #ffffff;
      box-shadow: 0 14px 22px rgba(245, 158, 11, 0.25);
    }
    .simple-fab--primary {
      background: linear-gradient(135deg, #f59e0b, #f97316);
      color: #0b1220;
      border-color: rgba(245, 158, 11, 0.9);
    }
    .simple-fab--ghost {
      background: rgba(248, 250, 252, 0.92);
      color: #0f172a;
      border-color: rgba(148, 163, 184, 0.4);
    }
    .simple-tool-btn.is-active {
      border-color: rgba(245, 158, 11, 0.75);
      box-shadow: 0 18px 28px rgba(245, 158, 11, 0.24);
    }
    .simple-fab[data-tooltip]:hover::after {
      content: attr(data-tooltip);
      position: absolute;
      left: calc(100% + 10px);
      top: 50%;
      transform: translateY(-50%);
      background: rgba(15, 23, 42, 0.95);
      color: #f8fafc;
      font-size: 10px;
      letter-spacing: 0.6px;
      text-transform: uppercase;
      padding: 6px 10px;
      border-radius: 999px;
      white-space: nowrap;
      border: 1px solid rgba(148, 163, 184, 0.25);
      box-shadow: 0 12px 24px rgba(15, 23, 42, 0.35);
      z-index: 60;
    }
    .simple-menu {
      position: absolute;
      left: 0;
      bottom: calc(100% + 12px);
      background: #ffffff;
      border-radius: 16px;
      border: 1px solid rgba(148, 163, 184, 0.4);
      box-shadow: var(--shadow);
      padding: 12px;
      display: none;
      flex-direction: column;
      gap: 8px;
      min-width: 200px;
      z-index: 7;
    }
    .simple-menu.is-open {
      display: flex;
    }
    .simple-menu__title {
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      color: #64748b;
      margin-bottom: 2px;
    }
    .simple-menu__item {
      border: 1px solid rgba(148, 163, 184, 0.5);
      background: linear-gradient(180deg, #ffffff, #f1f5f9);
      padding: 10px 12px;
      border-radius: 12px;
      font-size: 12px;
      font-weight: 600;
      cursor: pointer;
      text-align: left;
      transition: transform 160ms ease, border-color 160ms ease, box-shadow 160ms ease, color 160ms ease;
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .simple-menu__item svg {
      width: 16px;
      height: 16px;
      stroke: currentColor;
      fill: none;
      stroke-width: 1.8;
      stroke-linecap: round;
      stroke-linejoin: round;
    }
    .simple-menu__item:hover {
      transform: translateY(-1px);
      border-color: rgba(15, 118, 110, 0.45);
      color: #0f766e;
      box-shadow: 0 12px 18px rgba(15, 118, 110, 0.18);
    }
    .simple-toggle {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
    }
    .simple-toggle__meta {
      display: flex;
      flex-direction: column;
      gap: 4px;
    }
    .simple-toggle__label {
      font-weight: 600;
    }
    .simple-switch {
      position: relative;
      width: 44px;
      height: 24px;
      flex: 0 0 auto;
    }
    .simple-switch input {
      opacity: 0;
      width: 0;
      height: 0;
      position: absolute;
    }
    .simple-switch__track {
      position: absolute;
      inset: 0;
      background: rgba(148, 163, 184, 0.4);
      border-radius: 999px;
      transition: background 160ms ease;
    }
    .simple-switch__thumb {
      position: absolute;
      top: 3px;
      left: 3px;
      width: 18px;
      height: 18px;
      border-radius: 50%;
      background: #ffffff;
      box-shadow: 0 6px 12px rgba(15, 23, 42, 0.2);
      transition: transform 160ms ease;
    }
    .simple-switch input:checked + .simple-switch__track {
      background: rgba(15, 118, 110, 0.7);
    }
    .simple-switch input:checked + .simple-switch__track .simple-switch__thumb {
      transform: translateX(20px);
    }
    .sidebar {
      grid-area: rail;
      width: 92px;
      background: linear-gradient(180deg, var(--rail-bg) 0%, #101827 70%, #0f172a 100%);
      border-right: 1px solid var(--rail-border);
      display: flex;
      flex-direction: column;
      gap: 18px;
      padding: 18px 12px;
      align-items: center;
      box-shadow: inset -1px 0 0 rgba(255, 255, 255, 0.06), 6px 0 18px rgba(15, 23, 42, 0.22);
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
      width: 30px;
      height: 1px;
      background: rgba(148, 163, 184, 0.35);
      border-radius: 999px;
      margin: 6px 0;
    }
    .sidebar__btn {
      width: 50px;
      height: 50px;
      border-radius: 14px;
      border: 1px solid rgba(148, 163, 184, 0.25);
      background: rgba(148, 163, 184, 0.12);
      color: #e2e8f0;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      position: relative;
      transition: border-color 160ms ease, background 160ms ease, color 160ms ease, transform 160ms ease, box-shadow 160ms ease;
      box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.3);
    }
    .sidebar__btn:hover {
      border-color: rgba(245, 158, 11, 0.7);
      background: rgba(245, 158, 11, 0.2);
      color: #ffffff;
      transform: translateY(-1px);
      box-shadow: 0 10px 18px rgba(245, 158, 11, 0.15);
    }
    .sidebar__btn--active {
      border-color: rgba(245, 158, 11, 0.9);
      background: rgba(245, 158, 11, 0.32);
      color: #ffffff;
    }
    .sidebar__btn--active::before {
      content: "";
      position: absolute;
      left: -12px;
      width: 6px;
      height: 28px;
      background: var(--accent);
      border-radius: 999px;
      box-shadow: 0 0 12px rgba(245, 158, 11, 0.6);
    }
    .sidebar__btn:focus-visible {
      outline: 2px solid var(--focus);
      outline-offset: 2px;
    }
    .sidebar__btn[data-tooltip]:hover::after {
      content: attr(data-tooltip);
      position: absolute;
      left: 56px;
      top: 50%;
      transform: translateY(-50%);
      background: rgba(15, 23, 42, 0.92);
      color: #fff;
      font-size: 11px;
      padding: 6px 10px;
      border-radius: 8px;
      white-space: nowrap;
      z-index: 200;
      border: 1px solid rgba(148, 163, 184, 0.2);
      box-shadow: 0 10px 18px rgba(15, 23, 42, 0.35);
    }
    .sidebar__icon {
      width: 20px;
      height: 20px;
      stroke: currentColor;
      stroke-width: 1.9;
      fill: none;
      stroke-linecap: round;
      stroke-linejoin: round;
    }
    .panel {
      grid-area: panel;
      width: 100%;
      border-left: 1px solid var(--border);
      padding: 18px 18px 24px;
      background: linear-gradient(180deg, var(--panel-bg), var(--surface));
      overflow-y: auto;
      box-shadow: var(--shadow);
    }
    .panel-inner {
      display: flex;
      flex-direction: column;
      gap: 22px;
      min-height: 100%;
      animation: panelFade 320ms ease-out;
    }
    .panel-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      padding: 18px;
      border-radius: var(--radius);
      background: linear-gradient(140deg, #ffffff, #eef3f7);
      border: 1px solid rgba(148, 163, 184, 0.32);
      box-shadow: var(--shadow-soft);
    }
    .panel-meta {
      display: flex;
      flex-direction: column;
      align-items: flex-end;
      gap: 8px;
      text-align: right;
    }
    .panel-meta__label {
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      color: var(--muted);
    }
    .panel-meta__value {
      font-size: 11px;
      font-weight: 600;
      padding: 6px 12px;
      border-radius: 999px;
      background: linear-gradient(120deg, rgba(15, 118, 110, 0.2), rgba(15, 118, 110, 0.05));
      color: #0f766e;
      border: 1px solid rgba(15, 118, 110, 0.32);
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    .panel-clear {
      align-self: flex-end;
    }
    .brand-title {
      font-family: var(--font-heading);
      font-size: 22px;
      font-weight: 600;
      letter-spacing: 0.3px;
    }
    .brand-sub { font-size: 12px; color: var(--muted); }
    .chip-row { display: flex; gap: 8px; flex-wrap: wrap; }
    .chip {
      font-size: 10px;
      padding: 6px 12px;
      border-radius: 999px;
      background: rgba(15, 23, 42, 0.04);
      color: #0b1220;
      border: 1px solid rgba(148, 163, 184, 0.45);
      text-transform: uppercase;
      letter-spacing: 0.5px;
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
      font-family: var(--font-heading);
      font-size: 13px;
      letter-spacing: 0.6px;
      text-transform: uppercase;
    }

    .tool-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 12px;
    }
    .tool-btn {
      border: 1px solid rgba(148, 163, 184, 0.5);
      background: linear-gradient(180deg, #ffffff, #eef2f7);
      padding: 12px 14px;
      border-radius: 14px;
      font-size: 12px;
      font-weight: 600;
      display: flex;
      align-items: center;
      gap: 8px;
      justify-content: flex-start;
      cursor: pointer;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      transition: transform 160ms ease, border-color 160ms ease, box-shadow 160ms ease, color 160ms ease;
      box-shadow: 0 10px 18px rgba(15, 23, 42, 0.08);
    }
    .tool-btn svg {
      width: 16px;
      height: 16px;
      stroke: currentColor;
      fill: none;
      stroke-width: 1.8;
      stroke-linecap: round;
      stroke-linejoin: round;
      flex: 0 0 auto;
    }
    .tool-btn:hover {
      transform: translateY(-1px);
      border-color: rgba(15, 118, 110, 0.45);
      box-shadow: 0 14px 20px rgba(15, 118, 110, 0.18);
      color: #0f766e;
    }
    .tool-btn.is-active {
      border-color: rgba(245, 158, 11, 0.65);
      background: linear-gradient(120deg, rgba(245, 158, 11, 0.24), rgba(245, 158, 11, 0.06));
      color: #92400e;
    }
    .tool-btn:disabled {
      opacity: 0.5;
      cursor: not-allowed;
      box-shadow: none;
      transform: none;
    }

    .card {
      background: var(--card-bg);
      border: 1px solid rgba(148, 163, 184, 0.45);
      border-radius: var(--radius);
      padding: 14px;
      box-shadow: var(--shadow-soft);
      position: relative;
    }
    .card::before {
      content: "";
      position: absolute;
      inset: 0;
      border-radius: inherit;
      border-top: 2px solid rgba(15, 118, 110, 0.18);
      pointer-events: none;
    }

    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      width: 100%;
      margin: 6px 0;
      padding: 10px 14px;
      border: 1px solid #d97706;
      background: linear-gradient(135deg, #f59e0b, #d97706);
      color: #fff;
      border-radius: 12px;
      font-weight: 600;
      font-size: 12px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      cursor: pointer;
      transition: transform 160ms ease, box-shadow 160ms ease, border-color 160ms ease, background 160ms ease;
    }
    .btn:hover { transform: translateY(-1px); box-shadow: 0 14px 20px rgba(217, 119, 6, 0.28); }
    .btn:disabled,
    .btn[disabled] {
      opacity: 0.55;
      cursor: not-allowed;
      transform: none;
      box-shadow: none;
    }
    .btn.btn-danger {
      border-color: rgba(239, 68, 68, 0.6);
      background: linear-gradient(135deg, #ef4444, #f97316);
      color: #fff;
    }
    .btn.btn-danger:hover { box-shadow: 0 14px 20px rgba(239, 68, 68, 0.28); }
    .btn.btn-ghost {
      width: auto;
      margin: 0;
      background: rgba(255, 255, 255, 0.7);
      color: var(--text);
      border-color: rgba(148, 163, 184, 0.55);
      box-shadow: none;
    }
    .btn.btn-ghost:hover { border-color: rgba(15, 118, 110, 0.6); color: #0f766e; }
    .btn-inline {
      width: auto;
      padding: 6px 10px;
      margin: 0;
      background: #fff;
      color: #1f2937;
      border-color: rgba(148, 163, 184, 0.6);
      box-shadow: none;
      text-transform: uppercase;
      letter-spacing: 0.3px;
      font-size: 11px;
    }
    .btn-inline:hover {
      border-color: rgba(15, 118, 110, 0.6);
      color: #0f766e;
      box-shadow: none;
    }
    .btn-inline.btn-danger {
      border-color: rgba(239, 68, 68, 0.5);
      color: #b91c1c;
      background: #fff;
    }
    .btn-inline.btn-danger:hover {
      border-color: #ef4444;
      color: #b91c1c;
      background: rgba(239, 68, 68, 0.08);
    }

    .small { font-size:11px; color:var(--muted); }
    .map-toggle {
      position: absolute;
      top: 16px;
      left: 16px;
      z-index: 10;
      padding: 8px 12px;
      border-radius: 999px;
      border: 1px solid rgba(148, 163, 184, 0.4);
      background: rgba(255, 255, 255, 0.92);
      font-size: 11px;
      font-weight: 600;
      cursor: pointer;
      letter-spacing: 0.4px;
      text-transform: uppercase;
      box-shadow: var(--shadow-soft);
      backdrop-filter: blur(6px);
    }
    .map-toggle:hover { border-color: rgba(15, 118, 110, 0.6); color: #0f766e; }
    .maplibregl-ctrl-group {
      border-radius: 14px;
      overflow: hidden;
      border: 1px solid rgba(148, 163, 184, 0.45);
      box-shadow: var(--shadow-soft);
      background: #ffffff;
    }
    .maplibregl-ctrl-group button {
      width: 34px;
      height: 34px;
    }
    input,
    select {
      width:100%;
      padding:10px 12px;
      margin:6px 0;
      border-radius: 10px;
      border: 1px solid rgba(148, 163, 184, 0.6);
      background: #f8fafc;
      font-family: inherit;
      font-size: 12px;
      color: var(--text);
    }
    input:focus,
    select:focus {
      outline: none;
      border-color: rgba(15, 118, 110, 0.7);
      box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.18);
    }
    .panel,
    .cabinet-modal__body,
    .form-modal__body,
    .panel-search__results {
      scrollbar-width: thin;
      scrollbar-color: rgba(148, 163, 184, 0.7) transparent;
    }
    .panel::-webkit-scrollbar,
    .cabinet-modal__body::-webkit-scrollbar,
    .form-modal__body::-webkit-scrollbar,
    .panel-search__results::-webkit-scrollbar {
      width: 10px;
    }
    .panel::-webkit-scrollbar-thumb,
    .cabinet-modal__body::-webkit-scrollbar-thumb,
    .form-modal__body::-webkit-scrollbar-thumb,
    .panel-search__results::-webkit-scrollbar-thumb {
      background: rgba(148, 163, 184, 0.6);
      border-radius: 999px;
      border: 3px solid transparent;
      background-clip: content-box;
    }
    .panel-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      margin-bottom: 10px;
    }
    .panel-row__label {
      font-size: 10px;
      color: var(--muted);
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    .layer-list {
      display: grid;
      gap: 8px;
    }
    .layer-toggle {
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 12px;
      color: #334155;
    }
    .layer-toggle input {
      accent-color: var(--accent-2);
    }
    .section-title {
      margin: 10px 0 6px;
      font-size: 12px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      font-family: var(--font-heading);
    }
    .details-header {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 12px;
      margin-bottom: 10px;
      flex-wrap: wrap;
    }
    .details-kicker {
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      color: var(--muted);
    }
    .details-title {
      font-size: 18px;
      font-weight: 600;
      margin-top: 2px;
      font-family: var(--font-heading);
      color: var(--text);
    }
    .details-actions-inline {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      align-items: center;
    }
    .details-actions-inline .btn {
      width: auto;
      margin: 0;
    }
    .detail-actions {
      display: grid;
      gap: 10px;
      margin: 12px 0 14px;
    }
    .action-block {
      border: 1px solid rgba(148, 163, 184, 0.45);
      border-radius: 14px;
      padding: 12px;
      background: linear-gradient(180deg, #ffffff, #f4f7fb);
      box-shadow: var(--shadow-soft);
      display: grid;
      gap: 8px;
    }
    .action-block__head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }
    .action-block__title {
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      color: #475569;
      font-weight: 600;
    }
    .action-block__hint {
      font-size: 11px;
      color: var(--muted);
    }
    .action-block__actions {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
    }
    .action-block__actions .btn {
      width: auto;
      margin: 0;
    }
    .action-block--danger {
      border-color: rgba(239, 68, 68, 0.35);
      background: rgba(239, 68, 68, 0.04);
    }
    .odf-item {
      display:flex;
      align-items:center;
      justify-content:space-between;
      padding:10px 12px;
      border:1px solid rgba(148, 163, 184, 0.48);
      border-radius: 14px;
      margin: 8px 0;
      background: linear-gradient(180deg, #ffffff, #f4f7fb);
      box-shadow: var(--shadow-soft);
      gap: 10px;
    }
    .odf-grid { display:grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap:12px 10px; }
    .odf-tray { margin: 10px 0 14px; }
    .odf-tray-title { font-size:12px; color:#374151; margin-bottom:8px; }
    .panel-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin: 8px 0 12px;
    }
    .panel-actions .btn {
      width: auto;
      margin: 0;
    }
    .row.row--right {
      justify-content: flex-end;
    }
    .panel-actions--mini { margin: 6px 0 8px; }
    .asset-form { margin: 14px 0 18px; }
    .asset-form--modal { margin: 0; }
    .asset-form.is-open { animation: form-pop 200ms ease; }
    .form-card {
      background: #ffffff;
      border: 1px solid rgba(148, 163, 184, 0.4);
      border-radius: 18px;
      padding: 16px;
      box-shadow: var(--shadow-soft);
    }
    .form-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      margin-bottom: 12px;
    }
    .form-title {
      font-family: var(--font-heading);
      font-size: 12px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      margin: 0;
    }
    .form-subtitle { font-size: 12px; color: var(--muted); }
    .form-chip {
      font-size: 9px;
      letter-spacing: 0.5px;
      text-transform: uppercase;
      padding: 4px 9px;
      border-radius: 999px;
      background: rgba(15, 118, 110, 0.12);
      color: #0f766e;
      border: 1px solid rgba(15, 118, 110, 0.25);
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
    .form-required { color: var(--accent); margin-left: 4px; }
    .form-hint { font-size: 11px; color: var(--muted); }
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
    .form-toggle {
      display: flex;
      align-items: center;
      gap: 8px;
      padding: 6px 10px;
      border-radius: 12px;
      background: rgba(248, 250, 252, 0.9);
      border: 1px solid rgba(148, 163, 184, 0.5);
      font-size: 11px;
      color: #475569;
      text-transform: uppercase;
      letter-spacing: 0.4px;
    }
    .form-toggle input {
      width: auto;
      margin: 0;
      accent-color: var(--accent-2);
    }
    .form-list {
      display: none;
      flex-direction: column;
      gap: 8px;
      padding: 10px;
      border-radius: 12px;
      border: 1px dashed rgba(148, 163, 184, 0.6);
      background: rgba(248, 250, 252, 0.85);
    }
    .form-list.is-open { display: flex; }
    .form-list__head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
    }
    .form-list__labels {
      display: grid;
      grid-template-columns: 1fr 1fr auto;
      gap: 8px;
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      color: #6b7280;
    }
    .form-list__row {
      display: grid;
      grid-template-columns: 1fr 1fr auto;
      gap: 8px;
      align-items: center;
    }
    .form-list__row input { margin: 0; }
    .form-list__row .btn-inline { margin: 0; }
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
      z-index: 4;
    }
    .port-wire {
      stroke: #0f766e;
      stroke-width: 2.4;
      fill: none;
      opacity: 0.65;
      stroke-linecap: round;
      transition: opacity 140ms ease, stroke-width 140ms ease, stroke 140ms ease;
    }
    .port-wires.is-focus .port-wire { opacity: 0.12; stroke-width: 1.4; }
    .port-wires.is-focus .port-wire.is-highlight {
      opacity: 1;
      stroke-width: 4.4;
      stroke: #0f172a;
    }
    .port-wire-label {
      font-size: 10px;
      fill: #0f172a;
      stroke: #f8fafc;
      stroke-width: 3;
      paint-order: stroke;
      text-anchor: middle;
      opacity: 0;
      transition: opacity 140ms ease;
      font-weight: 600;
    }
    .port-wire-label.is-visible { opacity: 1; }
    .odf-port { position: relative; z-index: 2; }
    .port {
      width: 34px;
      height: 34px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      border-radius: 12px;
      border: 1px solid #cbd5f5;
      background: linear-gradient(145deg, #f8fafc, #e2e8f0);
      font-weight: 600;
      font-size: 11px;
      color: #0f172a;
      box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.6), 0 4px 8px rgba(15, 23, 42, 0.08);
    }
    .port::before {
      content: "";
      position: absolute;
      width: 16px;
      height: 16px;
      border-radius: 50%;
      border: 2px solid #94a3b8;
      background: radial-gradient(circle at 35% 35%, #1f2937, #0f172a);
      box-shadow: inset 0 0 4px rgba(15, 23, 42, 0.4);
      top: 50%;
      left: 50%;
      transform: translate(-50%, -50%);
    }
    .port--odf {
      background: linear-gradient(145deg, #0f172a, #1f2937);
      border-color: #334155;
      color: #f8fafc;
      box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.8), 0 6px 12px rgba(15, 23, 42, 0.2);
    }
    .port--odf::before {
      background: radial-gradient(circle at 35% 35%, #0b1220, #020617);
      border-color: #38bdf8;
      box-shadow: inset 0 0 6px rgba(56, 189, 248, 0.35);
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
      background: radial-gradient(circle at 30% 30%, #f8fafc, #94a3b8);
      border-color: #64748b;
      color: #0f172a;
    }
    .port--olt .port-num {
      color: #f8fafc;
      text-shadow: 0 1px 2px rgba(15, 23, 42, 0.7);
    }
    .port--olt::before {
      border-color: #22c55e;
      background: #0f172a;
      box-shadow: 0 0 6px rgba(34, 197, 94, 0.45);
    }
    .port--olt::after {
      content: "";
      position: absolute;
      top: 6px;
      right: 6px;
      width: 6px;
      height: 6px;
      border-radius: 50%;
      background: var(--port-ring);
      box-shadow: 0 0 8px var(--port-glow);
    }
    .port--splitter {
      background: linear-gradient(145deg, #1e293b, #334155);
      border-color: #475569;
      color: #f8fafc;
    }
    .port--splitter::before {
      background: radial-gradient(circle at 35% 35%, #0b1220, #020617);
      border-color: #f59e0b;
      box-shadow: inset 0 0 6px rgba(245, 158, 11, 0.35);
    }
    .port--splitter-input {
      background: linear-gradient(145deg, #0f172a, #1f2937);
      border-color: #94a3b8;
      color: #f8fafc;
    }
    .port--splitter-input::before {
      border-color: #38bdf8;
      box-shadow: inset 0 0 6px rgba(56, 189, 248, 0.35);
    }
    .port--fiber {
      border-radius: 50%;
      background: radial-gradient(circle at 30% 30%, #ffffff, var(--fiber-color, #e2e8f0));
      border-color: rgba(15, 23, 42, 0.2);
      color: #0f172a;
    }
    .port--fiber::before {
      border-color: var(--fiber-color, #94a3b8);
      background: #0f172a;
      box-shadow: 0 0 6px rgba(15, 23, 42, 0.28);
    }
    .port-num {
      position: relative;
      z-index: 2;
      pointer-events: none;
      user-select: none;
    }
    .odf-port.traceable { cursor:pointer; }
    .odf-port.traceable:hover { box-shadow: 0 0 0 2px rgba(249, 115, 22, 0.4); }
    .odf-port[draggable="true"] { cursor: grab; }
    .odf-port.port-dragging { opacity: 0.6; border-style: dashed; }
    .odf-port.port-drop-target { border-color: var(--accent-2); box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.25); }
    body.port-drag-active .odf-port { transition: border-color 120ms ease, box-shadow 120ms ease; }
    .odf-port {
      --port-ring: #22c55e;
      --port-glow: rgba(34, 197, 94, 0.35);
      box-shadow: 0 0 0 2px var(--port-ring);
    }
    .odf-port::before {
      border-color: var(--port-ring);
      box-shadow: 0 0 6px var(--port-glow);
    }
    .odf-port.free,
    .odf-port.used,
    .odf-port.reserved {
      box-shadow: 0 0 0 2px var(--port-ring);
    }
    .odf-port.port-connected {
      --port-ring: var(--port-conn-color, #2563eb);
      --port-glow: var(--port-conn-glow, rgba(37, 99, 235, 0.5));
      box-shadow: 0 0 0 2px var(--port-ring), 0 0 14px var(--port-glow);
    }
    .panel-frame,
    .board-frame {
      border-radius: 16px;
      border: 1px solid rgba(148, 163, 184, 0.6);
      background: linear-gradient(180deg, #f8fafc, #e6ecf2);
      padding: 10px;
      position: relative;
      box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.08);
    }
    .odf-tray.is-wire-scope {
      border-color: rgba(37, 99, 235, 0.6);
      box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.2);
    }
    .board-frame {
      background: linear-gradient(180deg, #0b1220, #111827);
      border-color: #1f2937;
    }
    .panel-strip {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      padding: 8px 12px;
      border-radius: 12px;
      background: linear-gradient(90deg, #111827, #1f2937);
      color: #e5e7eb;
      font-size: 11px;
      letter-spacing: 0.4px;
      margin-bottom: 10px;
    }
    .cabinet-modal .panel-strip { cursor: grab; }
    .cabinet-card--cable .cabinet-card__head { cursor: grab; }
    .cabinet-modal [data-sort-type].is-sort-dragging {
      opacity: 0.6;
      border-style: dashed;
    }
    .cabinet-modal [data-sort-type].is-sort-over {
      border-color: rgba(37, 99, 235, 0.7);
      box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.2);
    }
    body.cabinet-sort-active { cursor: grabbing; }
    .panel-strip--board {
      background: linear-gradient(90deg, #0b1220, #111827);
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
      border-radius: 14px;
      background: linear-gradient(180deg, #ffffff, #f3f6f9);
      border: 1px solid #d2dbe6;
      padding: 12px;
      position: relative;
    }
    .panel-face--board {
      background: linear-gradient(180deg, #0f172a, #1f2937);
      border-color: #1f2937;
    }
    .panel-face__label {
      position: absolute;
      top: 8px;
      left: 12px;
      font-size: 9px;
      letter-spacing: 0.5px;
      text-transform: uppercase;
      color: var(--muted);
    }
    .panel-face--board .panel-face__label {
      color: #cbd5f5;
    }
    .panel-ports {
      margin-top: 18px;
    }
    .panel-search {
      position: sticky;
      top: 12px;
      z-index: 20;
      padding: 12px;
      border-radius: var(--radius);
      border: 1px solid rgba(148, 163, 184, 0.45);
      background: linear-gradient(180deg, #ffffff, #f4f7fb);
      box-shadow: var(--shadow-soft);
    }
    .panel-search__field {
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .panel-search__field input {
      flex: 1;
      height: 38px;
      border-radius: 12px;
      border: 1px solid rgba(148, 163, 184, 0.6);
      padding: 0 12px;
      font-size: 12px;
      color: var(--text);
      background: #f8fafc;
    }
    .panel-search__results {
      position: absolute;
      top: calc(100% + 6px);
      left: 0;
      right: 0;
      background: #ffffff;
      border: 1px solid rgba(148, 163, 184, 0.5);
      border-radius: 14px;
      box-shadow: 0 20px 40px rgba(15, 23, 42, 0.16);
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
      border-radius: 12px;
      cursor: pointer;
      font-size: 12px;
      color: var(--text);
    }
    .panel-search__item:hover {
      background: rgba(15, 118, 110, 0.08);
      color: #0f766e;
    }
    .panel-search__item small { display: block; color: var(--muted); font-size: 10px; }
    .panel-search__empty {
      padding: 8px 10px;
      font-size: 12px;
      color: var(--muted);
    }
    .maplibregl-popup.hover-popup { pointer-events: none; }
    .maplibregl-popup.hover-popup .maplibregl-popup-content {
      background: linear-gradient(160deg, #ffffff, #f3f6f9);
      border: 1px solid rgba(148, 163, 184, 0.4);
      border-radius: 14px;
      padding: 10px 12px;
      box-shadow: 0 18px 36px rgba(15, 23, 42, 0.18);
      color: var(--text);
      min-width: 180px;
    }
    .maplibregl-popup.hover-popup .maplibregl-popup-tip {
      border-top-color: #f1f5f9;
      border-bottom-color: #f1f5f9;
    }
    .hover-card {
      border-left: 3px solid rgba(15, 118, 110, 0.6);
      padding-left: 10px;
    }
    .hover-card__eyebrow {
      font-size: 10px;
      letter-spacing: 0.6px;
      text-transform: uppercase;
      color: var(--muted);
    }
    .hover-card__title {
      font-size: 13px;
      font-weight: 600;
      margin: 2px 0 6px;
      font-family: "Sora", sans-serif;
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
    .hover-card--manhole { border-color: #0f766e; }
    .hover-card--tower { border-color: #22c55e; }
    .hover-card--building { border-color: #2563eb; }
    .hover-card--cable { border-color: #334155; }
    body.modal-open { overflow: hidden; }
    .btn-cabinet-back { display: none; }
    body.cabinet-standalone #app {
      display: block;
      min-height: 100dvh;
      height: auto;
    }
    body.cabinet-standalone {
      height: auto;
      min-height: 100%;
      overflow: auto;
    }
    body.cabinet-standalone .sidebar,
    body.cabinet-standalone .panel {
      display: none;
    }
    body.cabinet-standalone #map {
      position: fixed;
      width: 1px;
      height: 1px;
      top: 0;
      left: 0;
      opacity: 0;
      pointer-events: none;
      border: 0;
      box-shadow: none;
    }
    body.cabinet-standalone.map-distribute-active #map {
      position: fixed;
      inset: 0;
      width: 100%;
      height: 100%;
      opacity: 1;
      pointer-events: auto;
      z-index: 10;
    }
    body.cabinet-standalone.map-distribute-active .cabinet-modal {
      display: none;
    }
    body.map-distribute-active {
      overflow: hidden;
    }
    body.cabinet-standalone .cabinet-modal {
      position: static;
      background: transparent;
      padding: 16px 0 32px;
    }
    body.cabinet-standalone .cabinet-modal__backdrop { display: none; }
    body.cabinet-standalone .cabinet-modal__panel {
      position: relative;
      margin: 0 auto;
      width: min(1280px, calc(100% - 48px));
      max-height: none;
      height: auto;
      box-shadow: var(--shadow);
    }
    body.cabinet-standalone .cabinet-modal__body {
      max-height: none;
      overflow: visible;
    }
    body.cabinet-standalone .cabinet-modal__actions [data-modal-close] {
      display: none;
    }
    body.cabinet-standalone .btn-cabinet-back {
      display: inline-flex;
    }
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
      background: rgba(15, 23, 42, 0.62);
      backdrop-filter: blur(8px);
    }
    .action-modal__panel {
      position: relative;
      width: min(440px, calc(100% - 32px));
      margin: 18vh auto;
      border-radius: 20px;
      border: 1px solid rgba(148, 163, 184, 0.45);
      background: linear-gradient(160deg, #ffffff, #eef2f7);
      box-shadow: 0 30px 80px rgba(15, 23, 42, 0.32);
      padding: 20px 22px;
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
      width: 42px;
      height: 42px;
      border-radius: 14px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 18px;
      font-weight: 600;
      color: #0f766e;
      background: rgba(15, 118, 110, 0.16);
      box-shadow: 0 8px 16px rgba(15, 118, 110, 0.2);
    }
    .action-modal__icon::before { content: "?"; }
    .action-modal__eyebrow {
      font-size: 10px;
      letter-spacing: 0.5px;
      text-transform: uppercase;
      color: var(--muted);
    }
    .action-modal__title {
      margin: 2px 0 0;
      font-size: 16px;
      font-weight: 600;
      color: var(--text);
      font-family: var(--font-heading);
    }
    .action-modal__message {
      font-size: 13px;
      color: var(--muted);
      margin: 0;
      line-height: 1.45;
    }
    .action-modal__field {
      display: flex;
      flex-direction: column;
      gap: 6px;
    }
    .action-modal__options {
      display: none;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 8px;
    }
    .action-modal__options.is-visible { display: grid; }
    .action-option {
      display: flex;
      align-items: center;
      gap: 8px;
      border-radius: 12px;
      border: 1px solid rgba(148, 163, 184, 0.45);
      background: #f8fafc;
      padding: 8px;
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      color: var(--text);
      cursor: pointer;
      transition: border-color 140ms ease, box-shadow 140ms ease, transform 140ms ease;
    }
    .action-option:hover {
      border-color: rgba(15, 118, 110, 0.5);
      transform: translateY(-1px);
    }
    .action-option.is-selected {
      border-color: rgba(15, 118, 110, 0.8);
      box-shadow: 0 0 0 2px rgba(15, 118, 110, 0.2);
    }
    .action-option__swatch {
      width: 18px;
      height: 18px;
      border-radius: 999px;
      border: 1px solid rgba(15, 23, 42, 0.2);
      background: var(--swatch, #e2e8f0);
      box-shadow: inset 0 0 0 2px rgba(255, 255, 255, 0.6);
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
      background: rgba(15, 118, 110, 0.16);
    }
    .action-modal.is-open .action-modal__panel { animation: action-pop 180ms ease; }
    .action-modal.is-open .action-modal__backdrop { animation: action-fade 180ms ease; }
    .form-modal {
      position: fixed;
      inset: 0;
      z-index: 70;
      display: none;
    }
    .form-modal.is-open { display: block; }
    .form-modal__backdrop {
      position: absolute;
      inset: 0;
      background: rgba(15, 23, 42, 0.6);
      backdrop-filter: blur(8px);
    }
    .form-modal__panel {
      position: relative;
      margin: 10vh auto;
      width: min(760px, calc(100% - 32px));
      max-height: calc(100vh - 20vh);
      background: linear-gradient(180deg, #ffffff, #eef2f7);
      border-radius: 20px;
      border: 1px solid rgba(148, 163, 184, 0.45);
      box-shadow: 0 30px 90px rgba(15, 23, 42, 0.35);
      display: flex;
      flex-direction: column;
      overflow: hidden;
    }
    .form-modal__header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 16px 20px;
      background: linear-gradient(90deg, #0a0f15, #111827);
      color: #f8fafc;
    }
    .form-modal__eyebrow {
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      color: #94a3b8;
    }
    .form-modal__title {
      margin: 2px 0 0;
      font-size: 18px;
      font-weight: 600;
      letter-spacing: 0.3px;
      font-family: var(--font-heading);
    }
    .form-modal__actions { display: flex; }
    .form-modal__actions .btn.btn-ghost {
      color: #e2e8f0;
      border-color: rgba(148, 163, 184, 0.45);
      background: rgba(15, 23, 42, 0.35);
    }
    .form-modal__actions .btn.btn-ghost:hover {
      color: #ffffff;
      border-color: rgba(248, 250, 252, 0.6);
      background: rgba(15, 23, 42, 0.55);
    }
    .form-modal__body {
      padding: 18px 20px 22px;
      overflow: auto;
      background: rgba(248, 250, 252, 0.9);
    }
    .form-modal.is-open .form-modal__panel { animation: action-pop 180ms ease; }
    .form-modal.is-open .form-modal__backdrop { animation: action-fade 180ms ease; }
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
      background: rgba(15, 23, 42, 0.55);
      backdrop-filter: blur(6px);
    }
    .cabinet-modal__panel {
      position: relative;
      margin: 28px auto;
      width: min(1280px, calc(100% - 32px));
      max-height: calc(100vh - 56px);
      background: linear-gradient(180deg, #ffffff, #eef2f7);
      border-radius: 20px;
      border: 1px solid rgba(148, 163, 184, 0.45);
      box-shadow: 0 34px 100px rgba(15, 23, 42, 0.38);
      display: flex;
      flex-direction: column;
      overflow: hidden;
    }
    .cabinet-modal__header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      padding: 18px 22px;
      background: linear-gradient(90deg, #0a0f15, #111827);
      color: #f8fafc;
    }
    .cabinet-modal__eyebrow {
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.7px;
      color: #94a3b8;
    }
    .cabinet-modal__title {
      margin: 2px 0 0;
      font-size: 18px;
      font-weight: 600;
      letter-spacing: 0.3px;
      font-family: var(--font-heading);
    }
    .cabinet-modal__actions {
      display: flex;
      gap: 8px;
    }
    .cabinet-modal__actions .btn.btn-ghost {
      color: #e2e8f0;
      border-color: rgba(148, 163, 184, 0.45);
      background: rgba(15, 23, 42, 0.35);
    }
    .cabinet-modal__actions .btn.btn-ghost:hover {
      color: #ffffff;
      border-color: rgba(248, 250, 252, 0.6);
      background: rgba(15, 23, 42, 0.55);
    }
    .cabinet-modal__meta {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      padding: 12px 20px;
      background: rgba(248, 250, 252, 0.95);
      border-bottom: 1px solid rgba(148, 163, 184, 0.4);
      font-size: 12px;
      color: #475569;
    }
    .cabinet-meta__item {
      padding: 4px 12px;
      border-radius: 999px;
      background: #ffffff;
      border: 1px solid rgba(148, 163, 184, 0.45);
      text-transform: uppercase;
      letter-spacing: 0.4px;
      font-size: 10px;
    }
    .cabinet-modal__body {
      padding: 20px 22px 24px;
      overflow: auto;
    }
    #cabinet-content { position: relative; }
    .cabinet-hint {
      font-size: 11px;
      color: #334155;
      background: #ffffff;
      border: 1px dashed rgba(148, 163, 184, 0.7);
      border-radius: 12px;
      padding: 10px 12px;
      margin-bottom: 14px;
    }
    .cabinet-grid {
      display: grid;
      grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
      gap: 18px;
    }
    .cabinet-grid--with-cables {
      grid-template-columns: minmax(0, 0.9fr) minmax(0, 1fr) minmax(0, 1fr);
    }
    .cabinet-grid--odf-cable {
      grid-template-columns: minmax(0, 0.9fr) minmax(0, 1.1fr);
    }
    .cabinet-grid--cable-closure {
      grid-template-columns: minmax(0, 0.9fr) minmax(0, 1.1fr);
    }
    .cabinet-section {
      display: flex;
      flex-direction: column;
      gap: 12px;
      padding: 14px;
      border-radius: 16px;
      border: 1px solid rgba(148, 163, 184, 0.4);
      background: rgba(255, 255, 255, 0.86);
      box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.05);
    }
    .cabinet-section--olt {
      background: rgba(15, 23, 42, 0.04);
    }
    .cabinet-section--cable {
      background: rgba(14, 116, 144, 0.05);
    }
    .cabinet-section__head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }
    .cabinet-section__head h3 {
      margin: 0;
      font-size: 12px;
      color: #0f172a;
      letter-spacing: 0.6px;
      text-transform: uppercase;
    }
    .cabinet-card {
      background: #ffffff;
      border: 1px solid rgba(148, 163, 184, 0.45);
      border-radius: 16px;
      padding: 14px;
      box-shadow: var(--shadow-soft);
    }
    .cabinet-card--olt {
      background: linear-gradient(180deg, #ffffff, #f8fafc);
    }
    .cabinet-card--cable {
      background: linear-gradient(180deg, #f8fafc, #eef2f7);
      border-color: rgba(148, 163, 184, 0.55);
    }
    .cabinet-card__head {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 12px;
      margin-bottom: 12px;
    }
    .cabinet-card__actions {
      display: flex;
      flex-direction: column;
      align-items: flex-end;
      gap: 6px;
    }
    .cabinet-card__title {
      font-size: 14px;
      font-weight: 600;
      color: #0f172a;
      margin-bottom: 4px;
      font-family: "Sora", sans-serif;
    }
    .cabinet-card__stats {
      font-size: 9px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      color: #475569;
      padding: 4px 10px;
      border-radius: 999px;
      background: rgba(15, 23, 42, 0.06);
      border: 1px solid rgba(148, 163, 184, 0.4);
      white-space: nowrap;
    }
    .cabinet-card__body {
      display: flex;
      flex-direction: column;
      gap: 10px;
    }
    .cabinet-grid--single {
      grid-template-columns: minmax(0, 1fr);
    }
    .cabinet-card--closure {
      background: linear-gradient(180deg, #f8fafc, #eef2ff);
      border-color: rgba(148, 163, 184, 0.55);
    }
    .cabinet-card--closure .panel-strip { cursor: default; }
    .cabinet-closure__scope {
      border-color: rgba(148, 163, 184, 0.55);
      background: linear-gradient(180deg, #f8fafc, #eef2ff);
    }
    .cabinet-closure__sections {
      display: grid;
      grid-template-columns: minmax(0, 1fr) minmax(0, 0.8fr);
      gap: 12px;
    }
    .cabinet-closure__section {
      display: flex;
      flex-direction: column;
      gap: 10px;
    }
    .cabinet-fiber-group {
      background: linear-gradient(180deg, #f8fafc, #f1f5f9);
      border-color: rgba(148, 163, 184, 0.55);
    }
    .cabinet-fiber-group--cable {
      background: linear-gradient(180deg, #f8fafc, #e2e8f0);
    }
    .fiber-grid {
      grid-template-columns: repeat(auto-fit, minmax(34px, 1fr));
      gap: 10px;
    }
    .panel-strip--fiber {
      background: linear-gradient(90deg, #0f172a, #1f2937);
      color: #e2e8f0;
    }
    .cabinet-form {
      display: none;
      flex-direction: column;
      gap: 10px;
      padding: 12px;
      border-radius: 14px;
      border: 1px dashed rgba(148, 163, 184, 0.6);
      background: rgba(248, 250, 252, 0.95);
      box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.04);
    }
    .cabinet-form.is-open { display: flex; }
    .cabinet-form__title {
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      color: #475569;
      font-weight: 600;
    }
    .cabinet-form__fields {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 10px;
    }
    .cabinet-form__actions {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
    }
    .btn-inline.btn-ghost {
      background: rgba(255, 255, 255, 0.6);
      border-color: rgba(148, 163, 184, 0.55);
      color: #475569;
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
      .cabinet-closure__sections { grid-template-columns: 1fr; }
      .cabinet-modal__panel {
        margin: 16px auto;
        max-height: calc(100vh - 32px);
        width: min(100%, calc(100% - 24px));
      }
      .form-modal__panel {
        margin: 12vh auto;
        max-height: calc(100vh - 24vh);
        width: min(100%, calc(100% - 24px));
      }
    }
    @media (max-width: 520px) {
      .form-grid { grid-template-columns: 1fr; }
      .cabinet-form__fields { grid-template-columns: 1fr; }
      .form-modal__panel {
        margin: 8px auto;
        max-height: calc(100vh - 16px);
        width: min(100%, calc(100% - 16px));
      }
      .panel-header {
        flex-direction: column;
        align-items: flex-start;
      }
      .panel-meta {
        align-items: flex-start;
        width: 100%;
      }
    }
    .odf-meta { display:flex; gap:8px; flex-wrap:wrap; font-size:12px; color:var(--muted); }
    .tube-list {
      display: flex;
      flex-direction: column;
      gap: 10px;
      margin-bottom: 10px;
    }
    .tube-card {
      border: 1px solid rgba(148, 163, 184, 0.45);
      border-radius: 14px;
      padding: 10px 12px;
      background: #ffffff;
      box-shadow: var(--shadow-soft);
    }
    .tube-card[open] { border-color: rgba(37, 99, 235, 0.5); }
    .tube-card__summary {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      cursor: pointer;
      list-style: none;
    }
    .tube-card__summary::-webkit-details-marker { display: none; }
    .tube-card__title {
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      color: #0f172a;
      font-weight: 600;
    }
    .tube-card__meta {
      font-size: 10px;
      color: var(--muted);
    }
    .tube-swatch {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 10px;
      padding: 4px 8px;
      border-radius: 999px;
      border: 1px solid rgba(148, 163, 184, 0.4);
      background: #ffffff;
      color: #334155;
      text-transform: uppercase;
      letter-spacing: 0.4px;
    }
    .tube-swatch::before {
      content: "";
      width: 8px;
      height: 8px;
      border-radius: 999px;
      background: var(--swatch, #e2e8f0);
      box-shadow: 0 0 0 2px rgba(15, 23, 42, 0.08);
      display: inline-block;
    }
    .tube-card__fibers {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
      margin-top: 8px;
    }
    .fiber-chip {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      border: 1px solid rgba(148, 163, 184, 0.5);
      background: #ffffff;
      border-radius: 999px;
      padding: 4px 8px;
      font-size: 10px;
      color: #0f172a;
      cursor: pointer;
      text-transform: uppercase;
      letter-spacing: 0.3px;
    }
    .fiber-chip::before {
      content: "";
      width: 8px;
      height: 8px;
      border-radius: 999px;
      background: var(--swatch, #e2e8f0);
      box-shadow: 0 0 0 2px rgba(15, 23, 42, 0.08);
      display: inline-block;
    }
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
    .trace-link:hover { color: #1d4ed8; }
    #trace { margin-top: 10px; }

    .help-list {
      margin: 0;
      padding-left: 16px;
      color: var(--muted);
      font-size: 11px;
      display: grid;
      gap: 6px;
    }
    .form-field-group {
      display: grid;
      gap: 12px;
      padding: 12px;
      border-radius: 12px;
      border: 1px dashed rgba(148, 163, 184, 0.5);
      background: #f8fafc;
    }

    .manual-hero {
      display: grid;
      gap: 10px;
    }
    .manual-hero__title { font-size: 18px; font-weight: 700; color: #0f172a; }
    .manual-hero__sub { font-size: 12px; color: var(--muted); line-height: 1.6; }
    .manual-grid {
      display: grid;
      gap: 12px;
    }
    .manual-card {
      background: linear-gradient(180deg, #ffffff, #f4f7fb);
      border: 1px solid rgba(148, 163, 184, 0.45);
      border-radius: 14px;
      padding: 14px;
      display: grid;
      gap: 10px;
      box-shadow: 0 12px 22px rgba(15, 23, 42, 0.08);
    }
    .manual-card__title {
      font-size: 13px;
      font-weight: 700;
      color: #0f172a;
    }
    .manual-card__desc {
      font-size: 12px;
      color: var(--muted);
      line-height: 1.6;
    }
    .manual-steps {
      display: grid;
      gap: 10px;
    }
    .manual-step {
      display: grid;
      grid-template-columns: 24px 1fr;
      gap: 10px;
      align-items: start;
      font-size: 12px;
      color: #0f172a;
    }
    .manual-step__badge {
      width: 24px;
      height: 24px;
      border-radius: 10px;
      background: #0f172a;
      color: #f8fafc;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 11px;
      font-weight: 700;
      box-shadow: 0 6px 12px rgba(15, 23, 42, 0.2);
    }
    .manual-figure {
      width: 100%;
      border-radius: 12px;
      background: linear-gradient(135deg, #f8fafc, #edf2f7);
      border: 1px solid rgba(148, 163, 184, 0.45);
      padding: 10px;
      display: grid;
      place-items: center;
    }
    .manual-figure svg { width: 100%; max-width: 260px; height: auto; }
    .manual-shortcuts {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
    }
    .manual-chip {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 6px 10px;
      border-radius: 999px;
      background: #f1f5f9;
      color: #0f172a;
      font-size: 11px;
      font-weight: 600;
      border: 1px solid rgba(148, 163, 184, 0.45);
    }
    .manual-chip code {
      background: #0f172a;
      color: #f8fafc;
      padding: 2px 6px;
      border-radius: 6px;
      font-size: 10px;
    }
    .planner-tube {
      border: 1px solid rgba(148, 163, 184, 0.45);
      border-radius: 12px;
      padding: 12px;
      display: grid;
      gap: 10px;
      background: #ffffff;
      box-shadow: var(--shadow-soft);
    }
    .planner-tube.is-assigned {
      border-color: rgba(15, 118, 110, 0.55);
      box-shadow: 0 0 0 2px rgba(15, 118, 110, 0.12);
    }
    .planner-tube__head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      flex-wrap: wrap;
    }
    .planner-tube__actions {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
      justify-content: flex-end;
    }
    .planner-drag {
      border: 1px dashed rgba(148, 163, 184, 0.7);
      background: rgba(148, 163, 184, 0.12);
      color: #1f2937;
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      padding: 6px 10px;
      border-radius: 999px;
      cursor: grab;
      user-select: none;
    }
    .planner-drag:active { cursor: grabbing; }
    .planner-drag:focus-visible {
      outline: 2px solid var(--focus);
      outline-offset: 2px;
    }
    .planner-tube__title {
      font-size: 12px;
      font-weight: 700;
      color: #0f172a;
    }
    .planner-tube__sub {
      font-size: 11px;
      color: var(--muted);
    }
    .planner-tube__assigned {
      font-size: 11px;
      color: var(--muted);
      margin-top: 4px;
    }
    .planner-tube__split {
      display: none;
      gap: 10px;
    }
    .planner-tube__split.is-open {
      display: grid;
    }
    .planner-output {
      display: grid;
      grid-template-columns: auto 1fr 120px 120px;
      gap: 8px;
      align-items: center;
      font-size: 11px;
      color: #0f172a;
    }
    .planner-output__label {
      font-weight: 600;
      color: #0f172a;
    }
    .planner-output input,
    .planner-output select {
      font-size: 11px;
      padding: 6px 8px;
    }
    .planner-grid {
      display: grid;
      gap: 12px;
    }
    .planner-note {
      font-size: 11px;
      color: var(--muted);
      line-height: 1.5;
    }
    .map-planner {
      position: absolute;
      top: 16px;
      right: 16px;
      width: min(420px, calc(100% - 32px));
      max-height: calc(100% - 32px);
      overflow: auto;
      z-index: 25;
    }
    .map-planner__panel {
      background: linear-gradient(180deg, #ffffff, #f1f5f9);
      border: 1px solid rgba(148, 163, 184, 0.5);
      border-radius: 18px;
      box-shadow: var(--shadow);
      padding: 14px;
      display: grid;
      gap: 12px;
    }
    .map-planner__head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 12px 14px;
      border-radius: 14px;
      background: linear-gradient(90deg, #0a0f15, #111827);
      color: #f8fafc;
    }
    .map-planner__eyebrow {
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      color: #94a3b8;
    }
    .map-planner__title {
      margin: 2px 0 0;
      font-size: 16px;
      font-weight: 600;
      font-family: var(--font-heading);
    }
    .map-planner__actions {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
    }
    .map-planner__actions .btn.btn-ghost {
      color: #e2e8f0;
      border-color: rgba(148, 163, 184, 0.4);
      background: rgba(15, 23, 42, 0.35);
    }
    .map-planner__actions .btn.btn-ghost:hover {
      color: #ffffff;
      border-color: rgba(248, 250, 252, 0.6);
      background: rgba(15, 23, 42, 0.55);
    }
    .map-planner__hint {
      font-size: 11px;
      color: var(--muted);
      padding: 6px 4px 0;
    }
    .map-planner__hint[data-tone="active"] { color: #0f766e; }
    .map-planner__hint[data-tone="success"] { color: #047857; }
    .map-planner__hint[data-tone="warn"] { color: #b45309; }
    .map-planner .asset-form { margin: 0; }
    .map-planner .form-card {
      border: 0;
      box-shadow: none;
      padding: 0;
      background: transparent;
    }
    .map-routing-banner {
      position: absolute;
      left: 18px;
      top: 18px;
      z-index: 28;
      display: none;
      min-width: 240px;
      max-width: 360px;
      padding: 12px 14px;
      border-radius: 14px;
      border: 1px solid rgba(148, 163, 184, 0.5);
      background: rgba(15, 23, 42, 0.92);
      color: #f8fafc;
      box-shadow: 0 16px 32px rgba(15, 23, 42, 0.35);
      backdrop-filter: blur(6px);
    }
    .map-routing-banner.is-open { display: grid; gap: 6px; }
    .map-routing-banner__title {
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      color: #fbbf24;
    }
    .map-routing-banner__text {
      font-size: 12px;
      line-height: 1.5;
    }

    @media (max-width: 960px) {
      #app {
        grid-template-columns: 1fr;
        grid-template-rows: minmax(0, 55vh) auto minmax(0, 45vh);
        grid-template-areas: "map" "rail" "panel";
      }
      #map {
        height: 55vh;
        border-left: 0;
        border-right: 0;
      }
      .sidebar {
        width: 100%;
        height: 64px;
        flex-direction: row;
        border-right: 0;
        border-top: 1px solid var(--rail-border);
        padding: 8px 12px;
        box-shadow: 0 -8px 20px rgba(15, 23, 42, 0.08);
      }
      .sidebar__section {
        flex-direction: row;
        gap: 6px;
        justify-content: center;
      }
      .sidebar__btn {
        width: 44px;
        height: 44px;
        border-radius: 12px;
      }
      .sidebar__section--bottom { margin-top: 0; }
      .sidebar__divider { display: none; }
      .sidebar__btn[data-tooltip]:hover::after {
        left: 50%;
        top: -6px;
        transform: translate(-50%, -100%);
        z-index: 200;
      }
      .sidebar__btn--active::before {
        left: 50%;
        top: -10px;
        width: 24px;
        height: 4px;
        transform: translateX(-50%);
      }
      .panel {
        width: 100%;
        height: 45vh;
        border-left: 0;
        border-top: 1px solid var(--border);
        box-shadow: 0 -14px 30px rgba(15, 23, 42, 0.12);
      }
      .map-planner {
        top: 12px;
        right: auto;
        left: 50%;
        transform: translateX(-50%);
        width: min(92vw, 520px);
        max-height: 60vh;
      }
      body.simple-mode #app {
        grid-template-rows: minmax(0, 58vh) minmax(0, 42vh);
        grid-template-areas: "map" "panel";
      }
      body.simple-mode .sidebar {
        display: none;
      }
      body.simple-mode #map {
        height: 58vh;
      }
      body.simple-mode .panel {
        height: 42vh;
      }
      body.simple-mode .simple-tools {
        left: 16px;
        bottom: 16px;
      }
    }

    @media (max-width: 640px) {
      .tool-grid { grid-template-columns: 1fr; }
      .odf-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
      .map-planner {
        top: auto;
        bottom: 12px;
        max-height: 55vh;
      }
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
  <body class="{{ !empty($cabinetStandalone) ? 'cabinet-standalone' : '' }}" data-cabinet-standalone="{{ !empty($cabinetStandalone) ? 'true' : 'false' }}" data-cabinet-site-id="{{ $cabinetSiteId ?? '' }}" data-cabinet-asset-type="{{ $cabinetAssetType ?? '' }}" data-cabinet-asset-id="{{ $cabinetAssetId ?? '' }}" data-cabinet-view="{{ $cabinetView ?? '' }}">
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
        <button class="sidebar__btn" data-sidebar-tool="manual" data-tooltip="User Manual" aria-label="User Manual" aria-pressed="false">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <rect x="4" y="5" width="16" height="14" rx="2"></rect>
            <line x1="8" y1="9" x2="16" y2="9"></line>
            <line x1="8" y1="13" x2="16" y2="13"></line>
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
    <div id="map">
      <div class="simple-tools" id="simple-tools" aria-label="Quick tools">
        <div class="simple-tools__group">
          <button class="simple-fab simple-fab--primary" id="simple-add-toggle" type="button" data-tooltip="Add asset" aria-label="Add asset" aria-expanded="false" aria-controls="simple-add-menu">
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <line x1="12" y1="5" x2="12" y2="19"></line>
              <line x1="5" y1="12" x2="19" y2="12"></line>
            </svg>
          </button>
          <div class="simple-menu" id="simple-add-menu" role="menu" aria-hidden="true">
            <div class="simple-menu__title">Add asset</div>
            <button class="simple-menu__item simple-tool-btn panel-tool-btn" type="button" data-tool="site">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M6 14l6-8 6 8"></path>
                <line x1="8" y1="14" x2="8" y2="20"></line>
                <line x1="16" y1="14" x2="16" y2="20"></line>
              </svg>
              Add Site
            </button>
            <button class="simple-menu__item simple-tool-btn panel-tool-btn" type="button" data-tool="manhole">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <circle cx="12" cy="12" r="6"></circle>
                <line x1="8" y1="12" x2="16" y2="12"></line>
                <line x1="12" y1="8" x2="12" y2="16"></line>
              </svg>
              Add Manhole
            </button>
            <button class="simple-menu__item simple-tool-btn panel-tool-btn" type="button" data-tool="tower">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <line x1="12" y1="3" x2="12" y2="21"></line>
                <line x1="7" y1="8" x2="17" y2="8"></line>
                <line x1="9" y1="13" x2="15" y2="13"></line>
              </svg>
              Add Tower
            </button>
            <button class="simple-menu__item simple-tool-btn panel-tool-btn" type="button" data-tool="building">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <rect x="6" y="4" width="12" height="16" rx="2"></rect>
                <line x1="10" y1="8" x2="10" y2="10"></line>
                <line x1="14" y1="8" x2="14" y2="10"></line>
                <line x1="10" y1="12" x2="10" y2="14"></line>
                <line x1="14" y1="12" x2="14" y2="14"></line>
              </svg>
              Add Building
            </button>
          </div>
        </div>
        <div class="simple-tools__divider"></div>
        <button class="simple-fab simple-tool-btn panel-tool-btn" type="button" data-tool="move" data-tooltip="Move asset" aria-label="Move asset">
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <polyline points="6 9 12 3 18 9"></polyline>
            <polyline points="6 15 12 21 18 15"></polyline>
            <line x1="12" y1="4" x2="12" y2="20"></line>
          </svg>
        </button>
        <button class="simple-fab simple-tool-btn panel-tool-btn" type="button" data-tool="cable" data-tooltip="Draw cable" aria-label="Draw cable">
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M4 7c3 4 7 4 10 0s7-4 6 2"></path>
            <path d="M20 17c-3-4-7-4-10 0s-7 4-6-2"></path>
          </svg>
        </button>
        <button class="simple-fab simple-tool-btn panel-tool-btn" type="button" data-tool="connect-ports" data-tooltip="Connect ports" aria-label="Connect ports">
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M10 13a4 4 0 0 1 0-6l2-2a4 4 0 0 1 6 6l-1 1"></path>
            <path d="M14 11a4 4 0 0 1 0 6l-2 2a4 4 0 0 1-6-6l1-1"></path>
          </svg>
        </button>
        <button class="simple-fab simple-fab--ghost" id="simple-cancel-btn" type="button" data-tooltip="Cancel tool" aria-label="Cancel tool">
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <line x1="6" y1="6" x2="18" y2="18"></line>
            <line x1="6" y1="18" x2="18" y2="6"></line>
          </svg>
        </button>
        <div class="simple-tools__divider"></div>
        <button class="simple-fab simple-fab--ghost simple-panel-btn" type="button" data-panel="info" data-tooltip="Info panel" aria-label="Show info panel">
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <circle cx="12" cy="12" r="9"></circle>
            <line x1="12" y1="10" x2="12" y2="16"></line>
            <circle cx="12" cy="7" r="1"></circle>
          </svg>
        </button>
        <button class="simple-fab simple-fab--ghost simple-panel-btn" type="button" data-panel="settings" data-tooltip="Settings" aria-label="Open settings">
          <svg viewBox="0 0 24 24" aria-hidden="true">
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
    </div>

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
            <button class="btn btn-ghost panel-clear" id="tool-cancel" title="Clear tool (Esc)">Clear</button>
          </div>
        </header>
        <div class="panel-search" id="map-search">
          <div class="panel-search__field">
            <input id="map-search-input" placeholder="Search location or assets..." autocomplete="off" />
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
                <li>Press Esc or right-click to cancel the active tool.</li>
                <li>Use Clear to exit the current tool.</li>
              </ul>
            </div>
          </section>

          <section class="panel-view" data-panel="manual">
            <div class="section-head">
              <h3>User Manual</h3>
            </div>
            <div class="manual-grid">
              <div class="manual-card">
                <div class="manual-hero">
                  <div class="manual-hero__title">Fiber Studio Manual</div>
                  <div class="manual-hero__sub">
                    This guide walks you through the full workflow: place assets, draw cables,
                    connect ports, and trace fibers. Everything is visual and interactive.
                  </div>
                  <div class="manual-shortcuts">
                    <span class="manual-chip">Cancel tool <code>Esc</code></span>
                    <span class="manual-chip">Undo cable point <code>Backspace</code></span>
                    <span class="manual-chip">Quick cancel <code>Right Click</code></span>
                  </div>
                </div>
              </div>

              <div class="manual-card">
                <div class="manual-card__title">1) Place assets on the map</div>
                <div class="manual-card__desc">
                  Use <strong>Add / Edit</strong> to place Sites, Towers, Manholes, and Buildings.
                  Click once to choose the location, then fill in the form.
                </div>
                <div class="manual-steps">
                  <div class="manual-step">
                    <span class="manual-step__badge">1</span>
                    <span>Open the sidebar and select <strong>Add / Edit</strong>.</span>
                  </div>
                  <div class="manual-step">
                    <span class="manual-step__badge">2</span>
                    <span>Pick <strong>Add Site</strong>, <strong>Add Tower</strong>, or <strong>Add Manhole</strong>.</span>
                  </div>
                  <div class="manual-step">
                    <span class="manual-step__badge">3</span>
                    <span>Click the map to drop the pin, then save the details.</span>
                  </div>
                </div>
                <div class="manual-figure" aria-hidden="true">
                  <svg viewBox="0 0 320 140" role="img">
                    <rect x="10" y="10" width="300" height="120" rx="18" fill="#f8fafc" stroke="#e2e8f0"></rect>
                    <circle cx="80" cy="70" r="18" fill="#f97316"></circle>
                    <circle cx="160" cy="70" r="18" fill="#22c55e"></circle>
                    <circle cx="240" cy="70" r="18" fill="#0f766e"></circle>
                    <path d="M80 50 l6 14 h-12 z" fill="#fff"></path>
                    <path d="M160 56 v26" stroke="#fff" stroke-width="4" stroke-linecap="round"></path>
                    <path d="M240 58 a12 12 0 1 0 0.1 0" stroke="#fff" stroke-width="4" fill="none"></path>
                    <text x="80" y="110" text-anchor="middle" font-size="10" fill="#64748b">Site</text>
                    <text x="160" y="110" text-anchor="middle" font-size="10" fill="#64748b">Tower</text>
                    <text x="240" y="110" text-anchor="middle" font-size="10" fill="#64748b">Manhole</text>
                  </svg>
                </div>
              </div>

              <div class="manual-card">
                <div class="manual-card__title">2) Draw a cable between assets</div>
                <div class="manual-card__desc">
                  Use <strong>Draw Cable</strong> to create the cable route. The cable snaps to
                  the asset pins automatically.
                </div>
                <div class="manual-steps">
                  <div class="manual-step">
                    <span class="manual-step__badge">1</span>
                    <span>Select <strong>Connect / Splice</strong> then <strong>Draw Cable</strong>.</span>
                  </div>
                  <div class="manual-step">
                    <span class="manual-step__badge">2</span>
                    <span>Click the start asset, then click route points to shape the path.</span>
                  </div>
                  <div class="manual-step">
                    <span class="manual-step__badge">3</span>
                    <span>Click the end asset, set tube/core counts, and save.</span>
                  </div>
                </div>
                <div class="manual-figure" aria-hidden="true">
                  <svg viewBox="0 0 320 140" role="img">
                    <rect x="12" y="12" width="296" height="116" rx="16" fill="#f8fafc" stroke="#e2e8f0"></rect>
                    <circle cx="70" cy="85" r="16" fill="#f97316"></circle>
                    <circle cx="250" cy="55" r="16" fill="#22c55e"></circle>
                    <path d="M70 85 C120 20, 200 120, 250 55" stroke="#0f172a" stroke-width="4" fill="none"></path>
                    <circle cx="150" cy="65" r="5" fill="#0f172a"></circle>
                    <circle cx="200" cy="85" r="5" fill="#0f172a"></circle>
                  </svg>
                </div>
              </div>

              <div class="manual-card">
                <div class="manual-card__title">3) Connect ports in cabinet view</div>
                <div class="manual-card__desc">
                  Open the cabinet view from a site or tower, then connect ODF/OLT ports
                  by dragging between them.
                </div>
                <div class="manual-steps">
                  <div class="manual-step">
                    <span class="manual-step__badge">1</span>
                    <span>Open a site/tower and choose <strong>Cabinet View</strong>.</span>
                  </div>
                  <div class="manual-step">
                    <span class="manual-step__badge">2</span>
                    <span>Drag from one port to another port to create a connection.</span>
                  </div>
                  <div class="manual-step">
                    <span class="manual-step__badge">3</span>
                    <span>Hover a port to highlight its cable and label.</span>
                  </div>
                </div>
                <div class="manual-figure" aria-hidden="true">
                  <svg viewBox="0 0 320 140" role="img">
                    <rect x="10" y="12" width="140" height="116" rx="12" fill="#0f172a"></rect>
                    <rect x="170" y="12" width="140" height="116" rx="12" fill="#0f172a"></rect>
                    <circle cx="60" cy="50" r="10" fill="#22c55e"></circle>
                    <circle cx="60" cy="90" r="10" fill="#22c55e"></circle>
                    <circle cx="210" cy="50" r="10" fill="#22c55e"></circle>
                    <circle cx="210" cy="90" r="10" fill="#22c55e"></circle>
                    <path d="M60 50 C120 30, 150 30, 210 50" stroke="#60a5fa" stroke-width="4" fill="none"></path>
                    <path d="M60 90 C120 110, 150 110, 210 90" stroke="#60a5fa" stroke-width="4" fill="none"></path>
                  </svg>
                </div>
              </div>

              <div class="manual-card">
                <div class="manual-card__title">4) Move assets and search</div>
                <div class="manual-card__desc">
                  Reposition assets using <strong>Move Asset</strong>, or use the search bar to
                  jump to a location instantly.
                </div>
                <div class="manual-steps">
                  <div class="manual-step">
                    <span class="manual-step__badge">1</span>
                    <span>Select <strong>Move Asset</strong> and drag the pin.</span>
                  </div>
                  <div class="manual-step">
                    <span class="manual-step__badge">2</span>
                    <span>Use the search box to find locations or assets (sites, towers, boxes).</span>
                  </div>
                </div>
                <div class="manual-figure" aria-hidden="true">
                  <svg viewBox="0 0 320 140" role="img">
                    <rect x="10" y="12" width="300" height="116" rx="16" fill="#f8fafc" stroke="#e2e8f0"></rect>
                    <rect x="40" y="30" width="120" height="16" rx="8" fill="#e2e8f0"></rect>
                    <circle cx="190" cy="80" r="18" fill="#2563eb"></circle>
                    <path d="M190 62 l6 14 h-12 z" fill="#fff"></path>
                    <path d="M225 80 h40" stroke="#0f172a" stroke-width="3" stroke-dasharray="4 6"></path>
                  </svg>
                </div>
              </div>

              <div class="manual-card">
                <div class="manual-card__title">5) Trace fibers</div>
                <div class="manual-card__desc">
                  Click a port in the cabinet to trace the path across cables, closures,
                  and splitters. The highlighted path shows the route end-to-end.
                </div>
                <div class="manual-steps">
                  <div class="manual-step">
                    <span class="manual-step__badge">1</span>
                    <span>Open the cabinet view and click any port.</span>
                  </div>
                  <div class="manual-step">
                    <span class="manual-step__badge">2</span>
                    <span>Follow the highlighted route to see the fiber path.</span>
                  </div>
                </div>
                <div class="manual-figure" aria-hidden="true">
                  <svg viewBox="0 0 320 140" role="img">
                    <rect x="10" y="12" width="300" height="116" rx="16" fill="#f8fafc" stroke="#e2e8f0"></rect>
                    <circle cx="70" cy="70" r="12" fill="#22c55e"></circle>
                    <circle cx="160" cy="40" r="10" fill="#f97316"></circle>
                    <circle cx="240" cy="90" r="12" fill="#0f766e"></circle>
                    <path d="M70 70 C110 20, 150 20, 160 40" stroke="#f97316" stroke-width="4" fill="none"></path>
                    <path d="M160 40 C190 80, 220 110, 240 90" stroke="#f97316" stroke-width="4" fill="none"></path>
                  </svg>
                </div>
              </div>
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
              <button class="tool-btn panel-tool-btn" id="tool-site" data-tool="site">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <path d="M6 14l6-8 6 8"></path>
                  <line x1="8" y1="14" x2="8" y2="20"></line>
                  <line x1="16" y1="14" x2="16" y2="20"></line>
                </svg>
                Add Site
              </button>
              <button class="tool-btn panel-tool-btn" id="tool-manhole" data-tool="manhole">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <circle cx="12" cy="12" r="6"></circle>
                  <line x1="8" y1="12" x2="16" y2="12"></line>
                  <line x1="12" y1="8" x2="12" y2="16"></line>
                </svg>
                Add Manhole
              </button>
              <button class="tool-btn panel-tool-btn" id="tool-tower" data-tool="tower">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <line x1="12" y1="3" x2="12" y2="21"></line>
                  <line x1="7" y1="8" x2="17" y2="8"></line>
                  <line x1="9" y1="13" x2="15" y2="13"></line>
                </svg>
                Add Tower
              </button>
              <button class="tool-btn panel-tool-btn" id="tool-building" data-tool="building">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <rect x="6" y="4" width="12" height="16" rx="2"></rect>
                  <line x1="10" y1="8" x2="10" y2="10"></line>
                  <line x1="14" y1="8" x2="14" y2="10"></line>
                  <line x1="10" y1="12" x2="10" y2="14"></line>
                  <line x1="14" y1="12" x2="14" y2="14"></line>
                </svg>
                Add Building
              </button>
              <button class="tool-btn panel-tool-btn" id="tool-move" data-tool="move">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <polyline points="6 9 12 3 18 9"></polyline>
                  <polyline points="6 15 12 21 18 15"></polyline>
                  <line x1="12" y1="4" x2="12" y2="20"></line>
                </svg>
                Move Asset
              </button>
            </div>
            <div class="small">Pick a tool, then click the map. Click the active tool again or press Esc to exit.</div>
          </section>

          <section class="panel-view" data-panel="connect">
            <div class="section-head">
              <h3>Connect / Splice</h3>
            </div>
            <button class="tool-btn panel-tool-btn" id="tool-cable" data-tool="cable">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M4 7c3 4 7 4 10 0s7-4 6 2"></path>
                <path d="M20 17c-3-4-7-4-10 0s-7 4-6-2"></path>
              </svg>
              Draw Cable
            </button>
            <button class="tool-btn panel-tool-btn" id="tool-connect-ports" data-tool="connect-ports">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M10 13a4 4 0 0 1 0-6l2-2a4 4 0 0 1 6 6l-1 1"></path>
                <path d="M14 11a4 4 0 0 1 0 6l-2 2a4 4 0 0 1-6-6l1-1"></path>
              </svg>
              Connect Ports
            </button>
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
              <div class="simple-toggle">
                <div class="simple-toggle__meta">
                  <div class="simple-toggle__label">Simple mode</div>
                  <div class="small">Use floating buttons instead of the left sidebar.</div>
                </div>
                <label class="simple-switch">
                  <input type="checkbox" id="simple-mode-toggle" />
                  <span class="simple-switch__track">
                    <span class="simple-switch__thumb"></span>
                  </span>
                </label>
              </div>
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
            <div class="cabinet-modal__eyebrow" id="cabinet-eyebrow">Site Cabinet View</div>
            <h2 class="cabinet-modal__title" id="cabinet-title">Site</h2>
          </div>
          <div class="cabinet-modal__actions">
            <a class="btn btn-ghost btn-cabinet-back" href="/map">Back to Map</a>
            <button class="btn btn-ghost" type="button" data-modal-close>Close</button>
          </div>
        </header>
        <div class="cabinet-modal__meta" id="cabinet-meta"></div>
        <div class="cabinet-modal__body" id="cabinet-content"></div>
      </div>
    </div>
    <div id="form-modal" class="form-modal" aria-hidden="true">
      <div class="form-modal__backdrop" data-form-dismiss></div>
      <div class="form-modal__panel" role="dialog" aria-modal="true" aria-labelledby="form-modal-title">
        <header class="form-modal__header">
          <div>
            <div class="form-modal__eyebrow" id="form-modal-eyebrow">Create</div>
            <h2 class="form-modal__title" id="form-modal-title">New Asset</h2>
          </div>
          <div class="form-modal__actions">
            <button class="btn btn-ghost" type="button" data-form-dismiss>Close</button>
          </div>
        </header>
        <div class="form-modal__body" id="form-modal-body"></div>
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
        <div class="action-modal__options" id="action-modal-options"></div>
        <div class="action-modal__actions" id="action-modal-actions">
          <button class="btn btn-ghost" type="button" id="action-modal-cancel">Cancel</button>
          <button class="btn" type="button" id="action-modal-confirm">Confirm</button>
        </div>
      </div>
    </div>
  </div>
</body>
</html>
