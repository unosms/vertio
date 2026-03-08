<!doctype html>
<html>
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Fiber Map</title>
  <link rel="icon" type="image/png" href="{{ asset('logo.png') }}" />
  <meta name="app-base-url" content="{{ rtrim(url('/'), '/') }}" />

  <script>
    (function () {
      try {
        var storedTheme = localStorage.getItem("fiber-theme");
        var prefersDark =
          window.matchMedia &&
          window.matchMedia("(prefers-color-scheme: dark)").matches;
        var theme = storedTheme || (prefersDark ? "dark" : "light");
        if (theme === "dark") {
          document.documentElement.classList.add("theme-dark");
        }
      } catch (e) {}
    })();
  </script>

  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@500&family=IBM+Plex+Sans:wght@400;500;600&family=Sora:wght@500;600;700&display=swap" rel="stylesheet" />
  <link href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css" rel="stylesheet" />
  @vite(['resources/js/map/index.js'])
  <style>
    :root {
      --bg: #e7ebf0;
      --bg-2: #f6f8fb;
      --bg-glow-1: rgba(15, 118, 110, 0.1);
      --bg-glow-2: rgba(245, 158, 11, 0.12);
      --panel-bg: #fdfefe;
      --panel-header-bg: linear-gradient(140deg, #ffffff, #eef3f7);
      --panel-header-border: rgba(148, 163, 184, 0.32);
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
      --rail-bg: linear-gradient(180deg, #f8fafc 0%, #eef2f7 70%, #e2e8f0 100%);
      --rail-border: rgba(148, 163, 184, 0.32);
      --rail-text: #0b1220;
      --rail-btn-bg: rgba(15, 23, 42, 0.04);
      --rail-btn-border: rgba(148, 163, 184, 0.35);
      --rail-btn-hover-bg: rgba(15, 118, 110, 0.12);
      --rail-btn-hover-border: rgba(15, 118, 110, 0.4);
      --rail-btn-active-bg: rgba(245, 158, 11, 0.2);
      --rail-btn-active-border: rgba(245, 158, 11, 0.6);
      --rail-btn-active-text: #92400e;
      --tooltip-bg: rgba(15, 23, 42, 0.92);
      --tooltip-text: #ffffff;
      --surface: #f1f4f8;
      --surface-strong: #dbe3ec;
      --focus: rgba(15, 118, 110, 0.35);
      --chip-bg: rgba(15, 23, 42, 0.06);
      --chip-text: #475569;
      --btn-ghost-bg: rgba(255, 255, 255, 0.75);
      --btn-ghost-border: rgba(148, 163, 184, 0.55);
      --btn-ghost-text: #0b1220;
      --input-bg: #ffffff;
      --input-border: rgba(148, 163, 184, 0.45);
      --input-text: #0b1220;
      --input-placeholder: #94a3b8;
      --dock-bg: rgba(248, 250, 252, 0.95);
      --dock-border: rgba(148, 163, 184, 0.24);
      --dock-shadow: 0 20px 40px rgba(15, 23, 42, 0.15);
      --dock-btn-bg: rgba(255, 255, 255, 0.9);
      --dock-btn-border: rgba(148, 163, 184, 0.35);
      --dock-btn-text: #0f172a;
      --dock-btn-hover-border: rgba(245, 158, 11, 0.7);
      --dock-btn-hover-text: #0f172a;
      --dock-btn-ghost-bg: rgba(248, 250, 252, 0.92);
      --dock-btn-ghost-text: #0f172a;
      --layout-btn-bg: rgba(255, 255, 255, 0.95);
      --layout-btn-border: rgba(148, 163, 184, 0.4);
      --layout-btn-text: #0f172a;
      --tool-btn-bg: linear-gradient(180deg, #ffffff, #eef2f7);
      --tool-btn-border: rgba(148, 163, 184, 0.5);
      --grid-line: rgba(15, 23, 42, 0.04);
      --switch-track: rgba(148, 163, 184, 0.4);
      --switch-track-active: rgba(15, 118, 110, 0.7);
      --switch-thumb: #ffffff;
      --pin-site: #f97316;
      --pin-manhole: #0f766e;
      --pin-tower: #22c55e;
      --pin-building: #2563eb;
      --font-body: "IBM Plex Sans", sans-serif;
      --font-heading: "Sora", sans-serif;
      --font-mono: "IBM Plex Mono", monospace;
    }

    :root.theme-dark {
      --bg: #0b1220;
      --bg-2: #0f172a;
      --bg-glow-1: rgba(15, 118, 110, 0.18);
      --bg-glow-2: rgba(245, 158, 11, 0.18);
      --panel-bg: #0f172a;
      --panel-header-bg: linear-gradient(140deg, #111827, #0f172a);
      --panel-header-border: rgba(148, 163, 184, 0.2);
      --card-bg: #111827;
      --text: #f8fafc;
      --muted: #94a3b8;
      --border: rgba(148, 163, 184, 0.2);
      --rail-bg: linear-gradient(180deg, #0b1118 0%, #0f172a 70%, #111827 100%);
      --rail-border: rgba(148, 163, 184, 0.2);
      --rail-text: #e2e8f0;
      --rail-btn-bg: rgba(148, 163, 184, 0.12);
      --rail-btn-border: rgba(148, 163, 184, 0.25);
      --rail-btn-hover-bg: rgba(245, 158, 11, 0.2);
      --rail-btn-hover-border: rgba(245, 158, 11, 0.5);
      --rail-btn-active-bg: rgba(245, 158, 11, 0.3);
      --rail-btn-active-border: rgba(245, 158, 11, 0.7);
      --rail-btn-active-text: #f59e0b;
      --tooltip-bg: rgba(15, 23, 42, 0.96);
      --tooltip-text: #f8fafc;
      --surface: #101826;
      --surface-strong: #111827;
      --chip-bg: rgba(148, 163, 184, 0.2);
      --chip-text: #e2e8f0;
      --btn-ghost-bg: rgba(15, 23, 42, 0.65);
      --btn-ghost-border: rgba(148, 163, 184, 0.35);
      --btn-ghost-text: #e2e8f0;
      --input-bg: rgba(15, 23, 42, 0.8);
      --input-border: rgba(148, 163, 184, 0.3);
      --input-text: #f8fafc;
      --input-placeholder: #94a3b8;
      --dock-bg: rgba(15, 23, 42, 0.9);
      --dock-border: rgba(148, 163, 184, 0.25);
      --dock-shadow: 0 20px 40px rgba(0, 0, 0, 0.4);
      --dock-btn-bg: rgba(15, 23, 42, 0.6);
      --dock-btn-border: rgba(148, 163, 184, 0.3);
      --dock-btn-text: #e2e8f0;
      --dock-btn-hover-border: rgba(245, 158, 11, 0.7);
      --dock-btn-hover-text: #ffffff;
      --dock-btn-ghost-bg: rgba(30, 41, 59, 0.9);
      --dock-btn-ghost-text: #e2e8f0;
      --layout-btn-bg: rgba(15, 23, 42, 0.9);
      --layout-btn-border: rgba(148, 163, 184, 0.25);
      --layout-btn-text: #f8fafc;
      --tool-btn-bg: linear-gradient(180deg, #111827, #0f172a);
      --tool-btn-border: rgba(148, 163, 184, 0.25);
      --grid-line: rgba(148, 163, 184, 0.08);
      --switch-track: rgba(148, 163, 184, 0.3);
      --switch-track-active: rgba(15, 118, 110, 0.7);
      --switch-thumb: #f8fafc;
      --pin-site: #f97316;
      --pin-manhole: #0f766e;
      --pin-tower: #22c55e;
      --pin-building: #2563eb;
    }

    * { box-sizing: border-box; }
    html, body { height:100%; margin:0; }
    body {
      font-family: var(--font-body);
      background:
        radial-gradient(circle at 12% 18%, var(--bg-glow-1), transparent 44%),
        radial-gradient(circle at 88% 12%, var(--bg-glow-2), transparent 46%),
        linear-gradient(180deg, var(--bg-2) 0%, var(--bg) 100%);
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
        linear-gradient(var(--grid-line) 1px, transparent 1px),
        linear-gradient(90deg, var(--grid-line) 1px, transparent 1px);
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
      border-left: 1px solid var(--border);
      border-right: 1px solid var(--border);
      box-shadow: inset 0 0 0 1px var(--panel-header-border);
    }
    body.sidebar-collapsed #app {
      grid-template-columns: minmax(0, 1fr) minmax(360px, 520px);
      grid-template-areas: "map panel";
    }
    body.sidebar-collapsed .sidebar {
      display: none;
    }
    body.sidebar-collapsed #map {
      border-left: none;
    }
    body.panel-collapsed #app {
      grid-template-columns: 92px minmax(0, 1fr);
      grid-template-areas: "rail map";
    }
    body.panel-collapsed .panel {
      display: none;
    }
    body.panel-collapsed #map {
      border-right: none;
    }
    body.sidebar-collapsed.panel-collapsed #app {
      grid-template-columns: minmax(0, 1fr);
      grid-template-areas: "map";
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
    body.simple-mode.panel-collapsed #app {
      grid-template-columns: minmax(0, 1fr);
      grid-template-areas: "map";
    }
    .simple-tools {
      position: absolute;
      left: 24px;
      bottom: 24px;
      display: none;
      flex-direction: column;
      gap: 12px;
      z-index: 6;
      background: transparent;
      border: none;
      box-shadow: none;
      backdrop-filter: none;
      z-index: 14;
    }
    .simple-bulk-panel {
      position: absolute;
      left: 24px;
      bottom: 210px;
      width: min(320px, calc(100% - 48px));
      padding: 12px;
      border-radius: 16px;
      background: var(--card-bg);
      border: 1px solid var(--border);
      box-shadow: var(--shadow);
      z-index: 16;
      display: none;
      gap: 10px;
    }
    .simple-bulk-panel.is-open { display: grid; }
    .simple-bulk-panel__actions {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
    }
    .simple-bulk-panel__chips {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
    }
    .simple-tools__stack {
      display: flex;
      flex-direction: column;
      align-items: flex-start;
      gap: 12px;
    }
    .simple-tools__primary {
      display: flex;
      flex-direction: column;
      gap: 12px;
      padding: 12px;
      border-radius: 22px;
      background: var(--dock-bg);
      border: 1px solid var(--dock-border);
      box-shadow: var(--dock-shadow);
      backdrop-filter: blur(8px);
    }
    .simple-tools__secondary-row {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 12px;
      border-radius: 22px;
      background: var(--dock-bg);
      border: 1px solid var(--dock-border);
      box-shadow: var(--dock-shadow);
      backdrop-filter: blur(8px);
    }
    .simple-tools__secondary {
      display: flex;
      align-items: center;
      gap: 12px;
      flex-wrap: wrap;
    }
    .simple-tools__toggle {
      align-self: center;
    }
    .simple-tools__toggle .icon-collapsed {
      display: none;
    }
    .simple-tools.is-collapsed .simple-tools__toggle .icon-expanded {
      display: none;
    }
    .simple-tools.is-collapsed .simple-tools__toggle .icon-collapsed {
      display: inline;
    }
    .simple-tools.is-collapsed {
      padding: 10px;
    }
    body.simple-mode .simple-tools {
      display: flex;
    }
    body.cabinet-standalone .simple-tools {
      display: none;
    }
    .simple-tools.is-collapsed .simple-tools__primary {
      display: none;
    }
    .simple-tools.is-collapsed .simple-tools__secondary {
      display: none;
    }
    .simple-tools.is-collapsed .simple-tools__secondary-row {
      padding: 0;
      background: transparent;
      border: none;
      box-shadow: none;
      backdrop-filter: none;
    }
    @media (max-width: 900px) {
      .simple-tools__secondary-row {
        flex-wrap: wrap;
        justify-content: center;
      }
      .simple-tools__secondary {
        justify-content: center;
      }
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
      background: var(--border);
      border-radius: 999px;
    }
    .simple-fab {
      width: 46px;
      height: 46px;
      border-radius: 14px;
      border: 1px solid var(--dock-btn-border);
      background: var(--dock-btn-bg);
      color: var(--dock-btn-text);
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
      stroke-width: 1.5;
      stroke-linecap: round;
      stroke-linejoin: round;
    }
    .simple-fab:hover {
      transform: translateY(-1px);
      border-color: var(--dock-btn-hover-border);
      color: var(--dock-btn-hover-text);
      box-shadow: 0 14px 22px rgba(245, 158, 11, 0.25);
    }
    .simple-fab--primary {
      background: linear-gradient(135deg, #f59e0b, #f97316);
      color: #0b1220;
      border-color: rgba(245, 158, 11, 0.9);
    }
    .simple-fab--ghost {
      background: var(--dock-btn-ghost-bg);
      color: var(--dock-btn-ghost-text);
      border-color: var(--dock-btn-border);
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
      background: var(--tooltip-bg);
      color: var(--tooltip-text);
      font-size: 10px;
      letter-spacing: 0.6px;
      text-transform: uppercase;
      padding: 6px 10px;
      border-radius: 999px;
      white-space: nowrap;
      border: 1px solid var(--border);
      box-shadow: 0 12px 24px rgba(15, 23, 42, 0.35);
      z-index: 60;
    }
    .simple-menu {
      position: absolute;
      left: calc(100% + 14px);
      top: 0;
      background: var(--card-bg);
      border-radius: 16px;
      border: 1px solid var(--border);
      box-shadow: var(--shadow);
      padding: 12px;
      display: none;
      flex-direction: column;
      gap: 8px;
      min-width: 200px;
      z-index: 16;
      max-height: min(420px, calc(100vh - 160px));
      overflow: auto;
    }
    .map-bottom-bar {
      position: absolute;
      right: 24px;
      bottom: 24px;
      display: flex;
      align-items: center;
      justify-content: flex-end;
      gap: 12px;
      z-index: 6;
    }
    .layout-toggle {
      position: static;
      display: flex;
      flex-direction: column;
      gap: 10px;
      flex: 0 0 auto;
    }
    body.simple-mode .layout-toggle {
      display: flex;
    }
    body.simple-mode .layout-toggle [data-layout-toggle="sidebar"] {
      display: none;
    }
    .layout-toggle__btn {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 8px 12px;
      border-radius: 12px;
      border: 1px solid var(--layout-btn-border);
      background: var(--layout-btn-bg);
      color: var(--layout-btn-text);
      font-size: 10px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      cursor: pointer;
      box-shadow: var(--shadow-soft);
      transition: transform 160ms ease, border-color 160ms ease, box-shadow 160ms ease;
    }
    body.cabinet-standalone .layout-toggle,
    body.cabinet-standalone .map-bottom-bar {
      display: none;
    }
    @media (max-width: 720px) {
      .layout-toggle {
        flex-wrap: wrap;
        justify-content: flex-end;
      }
    }
    .layout-toggle__btn:hover {
      transform: translateY(-1px);
      border-color: rgba(15, 118, 110, 0.45);
      box-shadow: 0 14px 20px rgba(15, 118, 110, 0.18);
      color: var(--accent-2);
    }
    .layout-toggle__btn svg {
      width: 16px;
      height: 16px;
      stroke: currentColor;
      fill: none;
      stroke-width: 1.5;
      stroke-linecap: round;
      stroke-linejoin: round;
    }
    .layout-toggle__btn .icon-expanded { display: inline; }
    .layout-toggle__btn .icon-collapsed { display: none; }
    .layout-toggle__btn.is-collapsed .icon-expanded { display: none; }
    .layout-toggle__btn.is-collapsed .icon-collapsed { display: inline; }
    .simple-menu.is-open {
      display: flex;
    }
    .simple-menu__title {
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      color: var(--muted);
      margin-bottom: 2px;
    }
    .simple-menu__item {
      border: 1px solid var(--tool-btn-border);
      background: var(--tool-btn-bg);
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
      stroke-width: 1.5;
      stroke-linecap: round;
      stroke-linejoin: round;
    }
    .simple-menu__item:hover {
      transform: translateY(-1px);
      border-color: rgba(15, 118, 110, 0.45);
      color: var(--accent-2);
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
      background: var(--switch-track);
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
      background: var(--switch-thumb);
      box-shadow: 0 6px 12px rgba(15, 23, 42, 0.2);
      transition: transform 160ms ease;
    }
    .simple-switch input:checked + .simple-switch__track {
      background: var(--switch-track-active);
    }
    .simple-switch input:checked + .simple-switch__track .simple-switch__thumb {
      transform: translateX(20px);
    }
    .simple-range {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
    }
    .simple-range__control {
      display: flex;
      align-items: center;
      gap: 10px;
      flex: 0 0 auto;
    }
    .simple-range input[type="range"] {
      width: 140px;
      accent-color: var(--accent);
    }
    .simple-range__value {
      padding: 2px 8px;
      border-radius: 999px;
      border: 1px solid var(--border);
      background: var(--chip-bg);
      color: var(--chip-text);
      font-size: 10px;
      font-weight: 600;
    }
    .sidebar {
      grid-area: rail;
      width: 92px;
      background: var(--rail-bg);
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
      background: var(--rail-border);
      border-radius: 999px;
      margin: 6px 0;
    }
    .sidebar__btn {
      width: 50px;
      height: 50px;
      border-radius: 14px;
      border: 1px solid var(--rail-btn-border);
      background: var(--rail-btn-bg);
      color: var(--rail-text);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      position: relative;
      transition: border-color 160ms ease, background 160ms ease, color 160ms ease, transform 160ms ease, box-shadow 160ms ease;
      box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.18);
    }
    .sidebar__btn:hover {
      border-color: var(--rail-btn-hover-border);
      background: var(--rail-btn-hover-bg);
      color: var(--accent-2);
      transform: translateY(-1px);
      box-shadow: 0 10px 18px rgba(245, 158, 11, 0.15);
    }
    .sidebar__btn--active {
      border-color: var(--rail-btn-active-border);
      background: var(--rail-btn-active-bg);
      color: var(--rail-btn-active-text);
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
      background: var(--tooltip-bg);
      color: var(--tooltip-text);
      font-size: 11px;
      padding: 6px 10px;
      border-radius: 8px;
      white-space: nowrap;
      z-index: 220;
      border: 1px solid var(--border);
      box-shadow: 0 10px 18px rgba(15, 23, 42, 0.35);
    }
    .sidebar__btn[data-tooltip]:hover::after {
      pointer-events: none;
    }
    .sidebar__icon {
      width: 20px;
      height: 20px;
      stroke: currentColor;
      stroke-width: 1.5;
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
      background: var(--panel-header-bg);
      border: 1px solid var(--panel-header-border);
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
      background: var(--chip-bg);
      color: var(--chip-text);
      border: 1px solid var(--border);
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    .chip--accent {
      background: rgba(37, 99, 235, 0.15);
      color: #1d4ed8;
      border-color: rgba(37, 99, 235, 0.35);
    }
    .chip--muted {
      background: rgba(148, 163, 184, 0.15);
      color: var(--muted);
      border-color: rgba(148, 163, 184, 0.3);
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
      border: 1px solid var(--tool-btn-border);
      background: var(--tool-btn-bg);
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
      color: var(--text);
      transition: transform 160ms ease, border-color 160ms ease, box-shadow 160ms ease, color 160ms ease;
      box-shadow: 0 10px 18px rgba(15, 23, 42, 0.08);
    }
    .tool-btn svg {
      width: 16px;
      height: 16px;
      stroke: currentColor;
      fill: none;
      stroke-width: 1.5;
      stroke-linecap: round;
      stroke-linejoin: round;
      flex: 0 0 auto;
    }
    .tool-btn:hover {
      transform: translateY(-1px);
      border-color: rgba(15, 118, 110, 0.45);
      box-shadow: 0 14px 20px rgba(15, 118, 110, 0.18);
      color: var(--accent-2);
    }
    .tool-btn.is-active {
      border-color: rgba(245, 158, 11, 0.65);
      background: linear-gradient(120deg, rgba(245, 158, 11, 0.24), rgba(245, 158, 11, 0.06));
      color: var(--rail-btn-active-text);
    }
    .tool-btn:disabled {
      opacity: 0.5;
      cursor: not-allowed;
      box-shadow: none;
      transform: none;
    }

    .card {
      background: var(--card-bg);
      border: 1px solid var(--border);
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
      background: var(--btn-ghost-bg);
      color: var(--btn-ghost-text);
      border-color: var(--btn-ghost-border);
      box-shadow: none;
    }
    .btn.btn-ghost:hover { border-color: rgba(15, 118, 110, 0.6); color: var(--accent-2); }
    .btn-inline {
      width: auto;
      padding: 6px 10px;
      margin: 0;
      background: var(--card-bg);
      color: var(--text);
      border-color: var(--border);
      box-shadow: none;
      text-transform: uppercase;
      letter-spacing: 0.3px;
      font-size: 11px;
    }
    .btn-inline:hover {
      border-color: rgba(15, 118, 110, 0.6);
      color: var(--accent-2);
      box-shadow: none;
    }
    .btn-inline.btn-danger {
      border-color: rgba(239, 68, 68, 0.5);
      color: #b91c1c;
      background: var(--card-bg);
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
      border: 1px solid var(--btn-ghost-border);
      background: var(--btn-ghost-bg);
      font-size: 11px;
      font-weight: 600;
      cursor: pointer;
      letter-spacing: 0.4px;
      text-transform: uppercase;
      box-shadow: var(--shadow-soft);
      backdrop-filter: blur(6px);
    }
    .map-toggle:hover { border-color: rgba(15, 118, 110, 0.6); color: var(--accent-2); }
    .maplibregl-ctrl-group {
      border-radius: 14px;
      overflow: hidden;
      border: 1px solid var(--border);
      box-shadow: var(--shadow-soft);
      background: var(--card-bg);
    }
    .map-overlay-stack {
      position: absolute;
      top: 16px;
      left: 16px;
      z-index: 18;
      display: flex;
      flex-direction: column;
      gap: 12px;
      width: min(560px, calc(100% - 32px));
    }
    .tool-indicator {
      position: absolute;
      top: 16px;
      left: 50%;
      transform: translateX(-50%);
      z-index: 19;
      display: none;
      align-items: center;
      gap: 8px;
      padding: 8px 12px;
      border-radius: 999px;
      border: 1px solid var(--border);
      background: rgba(255, 255, 255, 0.92);
      box-shadow: var(--shadow-soft);
      color: var(--text);
      font-size: 12px;
      font-weight: 600;
      letter-spacing: 0.2px;
      pointer-events: none;
      backdrop-filter: blur(6px);
      max-width: min(520px, calc(100% - 32px));
    }
    .tool-indicator::before {
      content: "";
      width: 8px;
      height: 8px;
      border-radius: 50%;
      background: var(--accent-2);
      box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.18);
      flex: 0 0 auto;
    }
    .tool-indicator.is-active { display: inline-flex; }
    .tool-indicator.is-adding::before {
      background: var(--accent);
      box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.25);
    }
    .tool-indicator__hint { color: var(--muted); font-weight: 500; }
    .sidebar {
      position: relative;
      z-index: 14;
    }
    .map-legend-dock {
      position: static;
      display: flex;
      align-items: center;
      gap: 10px;
      flex: 0 1 auto;
      max-width: min(320px, 45vw);
    }
    .map-legend {
      padding: 0;
      border-radius: 14px;
      border: 1px solid var(--border);
      background: var(--card-bg);
      box-shadow: var(--shadow-soft);
      overflow: hidden;
      width: 100%;
    }
    .map-legend__summary {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      padding: 10px 12px;
      cursor: pointer;
      list-style: none;
      user-select: none;
    }
    .map-legend__summary::-webkit-details-marker {
      display: none;
    }
    .map-legend__title {
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      color: var(--muted);
    }
    .map-legend__chevron {
      width: 16px;
      height: 16px;
      stroke: var(--muted);
      fill: none;
      stroke-width: 1.5;
      stroke-linecap: round;
      stroke-linejoin: round;
      transition: transform 160ms ease;
    }
    .map-legend[open] .map-legend__chevron {
      transform: rotate(180deg);
    }
    .map-legend__body {
      display: flex;
      flex-direction: row;
      gap: 10px;
      padding: 0 12px 12px;
      flex-wrap: wrap;
    }
    .map-legend__item {
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 11px;
      color: var(--text);
      font-weight: 600;
    }
    .map-legend__count {
      margin-left: 2px;
      padding: 2px 6px;
      border-radius: 999px;
      background: var(--chip-bg);
      border: 1px solid var(--border);
      font-size: 10px;
      color: var(--chip-text);
    }
    .map-legend__label {
      color: var(--text);
    }
    .map-legend__icon {
      width: 20px;
      height: 20px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex: 0 0 auto;
      --pin-glyph: rgba(15, 23, 42, 0.72);
      --pin-window: rgba(255, 255, 255, 0.9);
    }
    .map-legend__icon svg {
      width: 20px;
      height: 20px;
      display: block;
    }
    .map-legend__icon .pin-base {
      fill: currentColor;
      stroke: rgba(255, 255, 255, 0.85);
      stroke-width: 1.2;
    }
    .map-legend__icon .pin-glyph {
      fill: var(--pin-glyph);
    }
    .map-legend__icon .pin-glyph--stroke {
      fill: none;
      stroke: var(--pin-glyph);
      stroke-width: 2.2;
      stroke-linecap: round;
      stroke-linejoin: round;
    }
    .map-legend__icon .pin-window {
      fill: var(--pin-window);
    }
    .theme-dark .map-legend__icon {
      --pin-glyph: rgba(15, 23, 42, 0.85);
      --pin-window: rgba(255, 255, 255, 0.85);
    }
    body.cabinet-standalone .map-overlay-stack,
    body.cabinet-standalone .map-legend-dock {
      display: none;
    }
    @media (max-width: 820px) {
      .map-bottom-bar {
        right: 16px;
        bottom: 88px;
        flex-direction: column-reverse;
        align-items: flex-end;
      }
      .map-legend-dock {
        max-width: min(320px, 80vw);
      }
    }
    .map-search-bar {
      position: static;
      width: 100%;
    }
    .map-search-bar .panel-search-stack {
      position: static;
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    @media (max-width: 820px) {
      .map-search-bar .panel-search-stack {
        grid-template-columns: 1fr;
      }
    }
    body.cabinet-standalone .map-search-bar {
      display: none;
    }
    .maplibregl-ctrl-group button {
      width: 34px;
      height: 34px;
    }
    input,
    select,
    textarea {
      width:100%;
      padding:10px 12px;
      margin:6px 0;
      border-radius: 10px;
      border: 1px solid var(--input-border);
      background: var(--input-bg);
      font-family: inherit;
      font-size: 12px;
      color: var(--input-text);
    }
    input::placeholder,
    select::placeholder,
    textarea::placeholder {
      color: var(--input-placeholder);
    }
    input:focus,
    select:focus,
    textarea:focus {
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
      display: grid;
      grid-template-columns: 18px 1fr;
      align-items: center;
      column-gap: 10px;
      font-size: 12px;
      color: var(--text);
      text-align: left;
    }
    .layer-toggle input {
      accent-color: var(--accent-2);
      margin: 0;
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
      border: 1px solid var(--border);
      border-radius: 14px;
      padding: 12px;
      background: var(--card-bg);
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
      color: var(--muted);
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
    .tower-fibers-panel {
      display: grid;
      gap: 8px;
      border: 1px solid var(--border);
      border-radius: 14px;
      padding: 10px;
      background: var(--card-bg);
      box-shadow: var(--shadow-soft);
      margin-bottom: 8px;
    }
    .tower-fibers-panel__head {
      display: flex;
      justify-content: flex-end;
      align-items: center;
    }
    .tower-fibers-panel__list {
      display: grid;
      gap: 8px;
    }
    .tower-fibers-cable {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 8px;
      background: var(--surface);
    }
    .tower-fibers-cable.is-selected {
      border-color: rgba(37, 99, 235, 0.45);
      box-shadow: 0 0 0 1px rgba(37, 99, 235, 0.12);
      background: color-mix(in srgb, var(--surface) 88%, #dbeafe 12%);
    }
    .tower-fibers-cable__meta {
      min-width: 0;
      display: grid;
      gap: 3px;
    }
    .tower-fibers-cable__name {
      font-size: 12px;
      font-weight: 600;
      color: var(--text);
    }
    .tower-fibers-cable__view.btn {
      width: auto;
      margin: 0;
      white-space: nowrap;
    }
    .tower-fibers-panel__body {
      border: 1px solid var(--border);
      border-radius: 12px;
      background: var(--surface);
      padding: 9px;
      display: grid;
      gap: 8px;
    }
    .tower-fibers-preview {
      font-size: 11px;
      color: var(--muted);
      border: 1px solid var(--border);
      border-radius: 10px;
      background: var(--card-bg);
      padding: 6px 8px;
    }
    .tower-fibers-tube {
      border: 1px solid var(--border);
      border-radius: 12px;
      background: var(--card-bg);
      padding: 8px;
    }
    .tower-fibers-tube[open] {
      border-color: rgba(37, 99, 235, 0.35);
    }
    .tower-fibers-tube__summary {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      list-style: none;
      cursor: pointer;
    }
    .tower-fibers-tube__summary::-webkit-details-marker { display: none; }
    .tower-fibers-tube__grid {
      display: grid;
      gap: 6px;
      margin-top: 8px;
    }
    .tower-fibers-core {
      border: 1px solid rgba(148, 163, 184, 0.35);
      border-radius: 10px;
      padding: 7px 8px;
      background: var(--surface);
    }
    .tower-fibers-core.is-selected {
      border-color: rgba(37, 99, 235, 0.45);
      box-shadow: 0 0 0 1px rgba(37, 99, 235, 0.12);
    }
    .tower-fibers-core__line {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      font-size: 12px;
      color: var(--text);
    }
    .tower-fibers-core__actions {
      margin-top: 6px;
      display: flex;
      justify-content: flex-end;
    }
    .tower-fibers-core__lifecycle.btn {
      width: auto;
      margin: 0;
      padding: 4px 8px;
      font-size: 11px;
    }
    .tower-fibers-lifecycle {
      border: 1px solid var(--border);
      border-radius: 12px;
      background: var(--card-bg);
      padding: 8px;
      display: grid;
      gap: 7px;
    }
    .tower-fibers-lifecycle__head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }
    .tower-fibers-lifecycle__title {
      font-size: 12px;
      font-weight: 600;
      color: var(--text);
    }
    .tower-fibers-lifecycle__list {
      display: grid;
      gap: 6px;
    }
    .tower-fibers-lifecycle__event {
      border: 1px solid rgba(148, 163, 184, 0.32);
      border-radius: 10px;
      padding: 7px 8px;
      background: var(--surface);
      display: grid;
      gap: 2px;
    }
    .tower-fibers-lifecycle__event-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }
    .tower-fibers-status {
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      border-width: 1px;
    }
    .tower-fibers-status--available {
      color: #047857;
      border-color: rgba(4, 120, 87, 0.3);
      background: rgba(4, 120, 87, 0.12);
    }
    .tower-fibers-status--occupied {
      color: #9a3412;
      border-color: rgba(154, 52, 18, 0.25);
      background: rgba(154, 52, 18, 0.12);
    }
    .tower-fibers-status--dropped {
      color: #b45309;
      border-color: rgba(180, 83, 9, 0.25);
      background: rgba(180, 83, 9, 0.12);
    }
    .tower-fibers-status--spliced {
      color: #1d4ed8;
      border-color: rgba(29, 78, 216, 0.25);
      background: rgba(29, 78, 216, 0.12);
    }
    .tower-fibers-status--reserved {
      color: #6b21a8;
      border-color: rgba(107, 33, 168, 0.25);
      background: rgba(107, 33, 168, 0.12);
    }
    .tower-fibers-toast {
      font-size: 11px;
      color: #b91c1c;
      border: 1px solid rgba(185, 28, 28, 0.26);
      background: rgba(185, 28, 28, 0.1);
      border-radius: 10px;
      padding: 7px 8px;
    }
    .connectivity-panel {
      display: grid;
      gap: 9px;
      border: 1px solid var(--border);
      border-radius: 14px;
      padding: 10px;
      background: var(--card-bg);
      box-shadow: var(--shadow-soft);
      margin-bottom: 8px;
    }
    .connectivity-panel__head {
      display: grid;
      gap: 3px;
    }
    .connectivity-tabs {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
    }
    .connectivity-tabs .btn {
      width: auto;
      margin: 0;
    }
    .connectivity-tabs .btn.is-active {
      border-color: rgba(37, 99, 235, 0.45);
      background: color-mix(in srgb, var(--surface) 82%, #dbeafe 18%);
    }
    .connectivity-tab-body {
      display: none;
      border: 1px solid var(--border);
      border-radius: 12px;
      background: var(--surface);
      padding: 9px;
      gap: 8px;
    }
    .connectivity-tab-body.is-active {
      display: grid;
    }
    .connectivity-grid {
      display: grid;
      gap: 10px;
      grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    }
    .connectivity-fiber-list,
    .connectivity-conn-list,
    .connectivity-splitter-list {
      display: grid;
      gap: 6px;
    }
    .connectivity-fiber-row,
    .connectivity-conn-row,
    .connectivity-splitter-row {
      border: 1px solid var(--border);
      border-radius: 10px;
      background: var(--card-bg);
      padding: 7px 8px;
      font-size: 12px;
    }
    .connectivity-conn-row__line {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
    }
    .connectivity-trace {
      display: grid;
      gap: 7px;
    }
    .connectivity-trace__row {
      display: grid;
      grid-template-columns: 24px minmax(0, 1fr);
      gap: 7px;
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 7px 8px;
      background: var(--card-bg);
    }
    .connectivity-trace__index {
      font-size: 11px;
      font-weight: 700;
      color: var(--muted);
      text-align: center;
      padding-top: 2px;
    }
    .connectivity-trace__line {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
      font-size: 12px;
    }
    .odf-item {
      display:flex;
      align-items:center;
      justify-content:space-between;
      padding:10px 12px;
      border:1px solid var(--border);
      border-radius: 14px;
      margin: 8px 0;
      background: var(--card-bg);
      box-shadow: var(--shadow-soft);
      gap: 10px;
    }
    .odf-grid { display:grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap:12px 10px; }
    .odf-grid--splitter {
      display: flex;
      flex-wrap: wrap;
      justify-content: flex-start;
      align-items: flex-start;
      gap: 16px 14px;
      padding: 2px 4px 14px;
      min-height: 54px;
    }
    .odf-grid--splitter .port--splitter {
      width: 38px;
      height: 38px;
      border-radius: 14px;
    }
    .odf-grid--splitter .port--splitter::before {
      width: 18px;
      height: 18px;
    }
    .odf-grid--splitter .port--splitter.port--has-power {
      margin-bottom: 16px;
    }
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
      background: var(--card-bg);
      border: 1px solid var(--border);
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
      color: var(--muted);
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
      background: var(--surface);
      border: 1px solid var(--border);
      font-size: 11px;
      color: var(--muted);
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
      border: 1px dashed var(--border);
      background: var(--surface);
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
      color: var(--muted);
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
    .port--onu {
      border-radius: 50%;
      background: radial-gradient(circle at 30% 30%, #fff7ed, #fdba74);
      border-color: #fb923c;
      color: #7c2d12;
    }
    .port--onu .port-num {
      color: #431407;
      text-shadow: 0 1px 1px rgba(255, 255, 255, 0.45);
    }
    .port--onu::before {
      border-color: #ea580c;
      background: #1f2937;
      box-shadow: 0 0 6px rgba(234, 88, 12, 0.5);
    }
    .port--onu::after {
      content: "";
      position: absolute;
      bottom: 6px;
      left: 6px;
      width: 6px;
      height: 6px;
      border-radius: 50%;
      background: #ea580c;
      box-shadow: 0 0 8px rgba(234, 88, 12, 0.5);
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
    .port--splitter.port--has-power {
      margin-bottom: 14px;
    }
    .port--splitter .port-power--splitter {
      position: absolute;
      bottom: -12px;
      left: 50%;
      transform: translateX(-50%);
      min-width: 34px;
      padding: 2px 6px;
      border-radius: 999px;
      border: 1px solid rgba(56, 189, 248, 0.75);
      background: rgba(248, 250, 252, 0.98);
      color: #0b1220;
      font-size: 10px;
      font-weight: 800;
      line-height: 1;
      letter-spacing: 0.2px;
      text-align: center;
      box-shadow: 0 5px 12px rgba(15, 23, 42, 0.2);
      pointer-events: none;
      z-index: 3;
      white-space: nowrap;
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
    .port--fiber.port--fiber-split-local {
      --port-ring: #f59e0b;
      --port-glow: rgba(245, 158, 11, 0.45);
    }
    .port--fiber .port-split-mark {
      position: absolute;
      top: -6px;
      right: -6px;
      width: 14px;
      height: 14px;
      border-radius: 999px;
      border: 1px solid rgba(255, 255, 255, 0.9);
      background: #f59e0b;
      color: #0f172a;
      font-size: 9px;
      font-weight: 800;
      line-height: 1;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      box-shadow: 0 4px 10px rgba(15, 23, 42, 0.22);
      pointer-events: none;
      z-index: 3;
    }
    .port--fiber .port-power {
      position: absolute;
      bottom: -10px;
      left: 50%;
      transform: translateX(-50%);
      font-size: 9px;
      font-weight: 700;
      line-height: 1;
      color: #0f172a;
      background: rgba(248, 250, 252, 0.96);
      border: 1px solid rgba(148, 163, 184, 0.6);
      border-radius: 999px;
      padding: 2px 5px;
      white-space: nowrap;
      box-shadow: 0 4px 10px rgba(15, 23, 42, 0.12);
      pointer-events: none;
    }
    .port--fiber.used .port-power {
      color: #0f172a;
      border-color: rgba(37, 99, 235, 0.4);
    }
    .port-num {
      position: relative;
      z-index: 2;
      pointer-events: none;
      user-select: none;
    }
    .odf-port.traceable { cursor:pointer; }
    .odf-port.traceable:hover { box-shadow: 0 0 0 2px rgba(249, 115, 22, 0.4); }
    .odf-port.is-jump-target-port {
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.42);
    }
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
    .cabinet-card.is-collapsed .cabinet-card__hint,
    .cabinet-card.is-collapsed .cabinet-card__body { display: none; }
    .cabinet-fiber-group.is-collapsed .panel-ports { display: none; }
    .odf-tray.is-collapsed .panel-body { display: none; }
    .panel-strip__actions {
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }
    .cabinet-toggle {
      width: 30px;
      height: 30px;
      border-radius: 999px;
      border: 1px solid var(--border);
      background: rgba(15, 23, 42, 0.12);
      color: #e2e8f0;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      transition: transform 0.2s ease, background 0.2s ease;
    }
    .cabinet-toggle svg {
      width: 16px;
      height: 16px;
      transition: transform 0.2s ease;
    }
    .cabinet-toggle--mini {
      width: 26px;
      height: 26px;
    }
    .cabinet-pin-toggle[aria-pressed="true"] {
      background: rgba(37, 99, 235, 0.18);
      border-color: rgba(37, 99, 235, 0.55);
      color: #1d4ed8;
    }
    .cabinet-card.is-collapsed .cabinet-card__collapse svg,
    .cabinet-fiber-group.is-collapsed .cabinet-toggle svg,
    .odf-tray.is-collapsed [data-panel-toggle] svg {
      transform: rotate(-90deg);
    }
    .cabinet-fiber-group.is-collapsed .cabinet-pin-toggle svg {
      transform: none;
    }
    .cabinet-modal [data-sort-type].is-sort-dragging {
      opacity: 0.6;
      border-style: dashed;
    }
    .cabinet-modal [data-sort-type].is-sort-over {
      border-color: rgba(37, 99, 235, 0.7);
      box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.2);
    }
    .cabinet-modal [data-sort-type="cable-tube"] > .panel-strip {
      cursor: grab;
    }
    body.cabinet-sort-active .cabinet-modal [data-sort-type="cable-tube"] > .panel-strip {
      cursor: grabbing;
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
    .panel-strip__title--fiber {
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }
    .panel-strip__dot {
      width: 8px;
      height: 8px;
      border-radius: 999px;
      background: var(--tube-color, #94a3b8);
      box-shadow: 0 0 0 2px rgba(15, 23, 42, 0.2);
      flex-shrink: 0;
    }
    .panel-strip__meta {
      font-size: 10px;
      opacity: 0.75;
    }
    .panel-face {
      border-radius: 14px;
      background: var(--card-bg);
      border: 1px solid var(--border);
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
    .panel-search-stack {
      position: sticky;
      top: 12px;
      z-index: 20;
      display: grid;
      gap: 12px;
    }
    .panel-search {
      position: relative;
      padding: 8px 10px;
      border-radius: var(--radius);
      border: 1px solid var(--border);
      background: var(--card-bg);
      box-shadow: var(--shadow-soft);
    }
    .panel-search__label {
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      color: var(--muted);
      margin-bottom: 4px;
    }
    .panel-search__field {
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .panel-search__field input {
      flex: 1;
      height: 32px;
      border-radius: 10px;
      border: 1px solid var(--input-border);
      padding: 0 12px;
      font-size: 12px;
      color: var(--input-text);
      background: var(--input-bg);
    }
    .panel-search__results {
      position: absolute;
      top: calc(100% + 6px);
      left: 0;
      right: 0;
      background: var(--card-bg);
      border: 1px solid var(--border);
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
      color: var(--accent-2);
    }
    .panel-search__item small { display: block; color: var(--muted); font-size: 10px; }
    .panel-search__empty {
      padding: 8px 10px;
      font-size: 12px;
      color: var(--muted);
    }
    .maplibregl-popup.hover-popup { pointer-events: none; }
    .maplibregl-popup.hover-popup .maplibregl-popup-content {
      background: var(--card-bg);
      border: 1px solid var(--border);
      border-radius: 14px;
      padding: 10px 12px;
      box-shadow: 0 18px 36px rgba(15, 23, 42, 0.18);
      color: var(--text);
      min-width: 180px;
    }
    .maplibregl-popup.hover-popup .maplibregl-popup-tip {
      border-top-color: var(--card-bg);
      border-bottom-color: var(--card-bg);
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
      color: var(--text);
    }
    .hover-card__row span:first-child { color: var(--muted); }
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
      width: min(1760px, calc(100% - 20px));
      max-height: none;
      height: auto;
      overflow: visible;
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
      border: 1px solid var(--border);
      background: var(--card-bg);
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
      border: 1px solid var(--border);
      background: var(--input-bg);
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
      border: 1px solid var(--border);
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
      background: linear-gradient(180deg, var(--panel-bg), var(--surface));
      border-radius: 20px;
      border: 1px solid var(--border);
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
      background: var(--panel-header-bg);
      color: var(--text);
    }
    .form-modal__eyebrow {
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      color: var(--muted);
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
      color: var(--btn-ghost-text);
      border-color: var(--btn-ghost-border);
      background: var(--btn-ghost-bg);
    }
    .form-modal__actions .btn.btn-ghost:hover {
      color: var(--accent-2);
      border-color: rgba(15, 118, 110, 0.6);
      background: var(--btn-ghost-bg);
    }
    .form-modal__body {
      padding: 18px 20px 22px;
      overflow: auto;
      background: var(--panel-bg);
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
      width: min(1720px, calc(100% - 20px));
      max-height: calc(100vh - 56px);
      background: linear-gradient(180deg, var(--panel-bg), var(--surface));
      border-radius: 20px;
      border: 1px solid var(--border);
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
      background: var(--panel-header-bg);
      color: var(--text);
    }
    .cabinet-modal__eyebrow {
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.7px;
      color: var(--muted);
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
      color: var(--btn-ghost-text);
      border-color: var(--btn-ghost-border);
      background: var(--btn-ghost-bg);
    }
    .cabinet-modal__actions .btn.btn-ghost:hover {
      color: var(--accent-2);
      border-color: rgba(15, 118, 110, 0.6);
      background: var(--btn-ghost-bg);
    }
    .cabinet-modal__meta {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      padding: 12px 20px;
      background: var(--surface);
      border-bottom: 1px solid var(--border);
      font-size: 12px;
      color: var(--muted);
    }
    .cabinet-meta__item {
      padding: 4px 12px;
      border-radius: 999px;
      background: var(--card-bg);
      border: 1px solid var(--border);
      text-transform: uppercase;
      letter-spacing: 0.4px;
      font-size: 10px;
    }
    .cabinet-modal__body {
      padding: 20px 22px 24px;
      overflow: auto;
    }
    #cabinet-content { position: relative; }
    .cabinet-workspace {
      display: grid;
      --cabinet-tools-expanded-width: 320px;
      --cabinet-tools-collapsed-width: 56px;
      --cabinet-tools-width: var(--cabinet-tools-expanded-width);
      grid-template-columns: var(--cabinet-tools-width) minmax(0, 1fr);
      gap: 16px;
      align-items: start;
      transition: grid-template-columns 180ms ease;
    }
    .cabinet-workspace.is-connect-collapsed {
      --cabinet-tools-width: var(--cabinet-tools-collapsed-width);
    }
    .cabinet-workspace__tools {
      position: sticky;
      top: 0;
      display: flex;
      flex-direction: column;
      gap: 10px;
      max-height: calc(100vh - 180px);
      overflow: hidden;
      padding-right: 4px;
      min-width: 0;
    }
    .cabinet-workspace__tools-content {
      display: flex;
      flex-direction: column;
      gap: 12px;
      min-height: 0;
      overflow: auto;
      padding-right: 2px;
    }
    .cabinet-connect-sidebar__toggle {
      width: 100%;
      min-height: 44px;
      padding: 10px 12px;
      border-radius: 14px;
      border: 1px solid var(--border);
      background: var(--card-bg);
      color: var(--text);
      display: inline-flex;
      align-items: center;
      justify-content: flex-start;
      gap: 8px;
      font-size: 12px;
      font-weight: 600;
      letter-spacing: 0.3px;
      cursor: pointer;
      box-shadow: var(--shadow-soft);
      transition: background 0.2s ease, border-color 0.2s ease;
    }
    .cabinet-connect-sidebar__toggle:hover {
      border-color: rgba(37, 99, 235, 0.45);
    }
    .cabinet-connect-sidebar__toggle:focus-visible {
      outline: 2px solid rgba(37, 99, 235, 0.4);
      outline-offset: 2px;
    }
    .cabinet-connect-sidebar__toggle-icon {
      width: 24px;
      height: 24px;
      border-radius: 999px;
      border: 1px solid var(--border);
      background: var(--surface);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 14px;
      line-height: 1;
      color: var(--muted);
      flex-shrink: 0;
    }
    .cabinet-connect-sidebar__toggle-label {
      white-space: nowrap;
      transition: opacity 0.15s ease, width 0.15s ease;
    }
    .cabinet-workspace.is-connect-collapsed .cabinet-workspace__tools {
      padding-right: 0;
    }
    .cabinet-workspace.is-connect-collapsed .cabinet-connect-sidebar__toggle {
      justify-content: center;
      padding: 10px 6px;
    }
    .cabinet-workspace.is-connect-collapsed .cabinet-connect-sidebar__toggle-label {
      width: 0;
      opacity: 0;
      overflow: hidden;
    }
    .cabinet-workspace.is-connect-collapsed .cabinet-workspace__tools-content {
      display: none;
    }
    .cabinet-workspace__main { min-width: 0; }
    .cabinet-tool-card {
      display: flex;
      flex-direction: column;
      gap: 10px;
      padding: 12px;
      border-radius: 14px;
      border: 1px solid var(--border);
      background: var(--card-bg);
      box-shadow: var(--shadow-soft);
    }
    .cabinet-tool-card__head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }
    .cabinet-tool-card__head h3 {
      margin: 0;
      font-size: 12px;
      letter-spacing: 0.4px;
      text-transform: uppercase;
      color: var(--text);
    }
    .cabinet-assistant__field {
      display: flex;
      flex-direction: column;
      gap: 6px;
    }
    .cabinet-assistant__field .btn {
      margin: 0;
      width: auto;
      align-self: flex-start;
    }
    .cabinet-assistant__actions {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
    }
    .cabinet-assistant__actions .btn {
      margin: 0;
      width: auto;
    }
    .cabinet-nav__list {
      display: flex;
      flex-direction: column;
      gap: 6px;
      max-height: 320px;
      overflow: auto;
      padding-right: 2px;
    }
    .cabinet-nav__item {
      display: grid;
      grid-template-columns: auto 1fr;
      align-items: center;
      column-gap: 8px;
      width: 100%;
      text-align: left;
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 7px 8px;
      background: var(--surface);
      color: var(--text);
      cursor: pointer;
      transition: border-color 140ms ease, box-shadow 140ms ease, transform 140ms ease;
    }
    .cabinet-nav__item:hover {
      border-color: rgba(15, 118, 110, 0.55);
      box-shadow: 0 0 0 2px rgba(15, 118, 110, 0.14);
      transform: translateY(-1px);
    }
    .cabinet-nav__item.is-active {
      border-color: rgba(37, 99, 235, 0.6);
      box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.18);
      background: rgba(37, 99, 235, 0.08);
    }
    .cabinet-nav__tag {
      font-size: 9px;
      letter-spacing: 0.5px;
      text-transform: uppercase;
      padding: 3px 6px;
      border-radius: 999px;
      border: 1px solid var(--border);
      background: var(--chip-bg);
      color: var(--chip-text);
      font-weight: 700;
    }
    .cabinet-nav__label {
      font-size: 12px;
      color: var(--text);
      white-space: nowrap;
      text-overflow: ellipsis;
      overflow: hidden;
    }
    .cabinet-hint {
      font-size: 11px;
      color: var(--muted);
      background: var(--card-bg);
      border: 1px dashed var(--border);
      border-radius: 12px;
      padding: 10px 12px;
      margin-bottom: 14px;
    }
    .cabinet-hint__actions {
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 8px 10px;
    }
    .cabinet-hint__actions .btn {
      margin: 0;
      width: auto;
    }
    .cabinet-hint__note {
      color: var(--muted);
      font-size: 11px;
    }
    .cabinet-context-bar {
      position: sticky;
      top: 0;
      z-index: 6;
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
      gap: 8px;
      padding: 10px;
      margin-bottom: 10px;
      border-radius: 12px;
      border: 1px solid var(--border);
      background: color-mix(in srgb, var(--card-bg) 92%, #ffffff 8%);
      box-shadow: var(--shadow-soft);
      backdrop-filter: blur(4px);
    }
    .cabinet-context-bar__item {
      display: flex;
      flex-direction: column;
      gap: 2px;
      min-width: 0;
    }
    .cabinet-context-bar__label {
      font-size: 10px;
      letter-spacing: 0.45px;
      text-transform: uppercase;
      color: var(--muted);
    }
    .cabinet-context-bar__value {
      font-size: 12px;
      font-weight: 600;
      color: var(--text);
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .cabinet-view-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin-bottom: 14px;
    }
    .cabinet-view-actions .btn {
      margin: 0;
      width: auto;
    }
    .cabinet-view-actions__summary {
      align-self: center;
      color: var(--muted);
      font-size: 11px;
    }
    .cabinet-flow-order {
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 8px;
      margin-bottom: 14px;
    }
    .cabinet-flow-order__label {
      font-size: 10px;
      letter-spacing: 0.45px;
      text-transform: uppercase;
      font-weight: 700;
      color: var(--muted);
    }
    .cabinet-flow-order__arrow {
      font-size: 12px;
      font-weight: 700;
      color: var(--muted);
      line-height: 1;
    }
    .cabinet-assistant__reason {
      color: #b45309;
      font-size: 11px;
      line-height: 1.35;
    }
    .cabinet-card.is-hidden-actionable {
      display: none;
    }
    .cabinet-section.is-hidden-actionable-section {
      display: none;
    }
    .cabinet-more {
      position: relative;
      display: inline-flex;
      margin: 0;
    }
    .cabinet-more__toggle {
      list-style: none;
      cursor: pointer;
      margin: 0;
      width: auto;
    }
    .cabinet-more__toggle::-webkit-details-marker {
      display: none;
    }
    .cabinet-more__menu {
      position: absolute;
      top: calc(100% + 6px);
      right: 0;
      min-width: 180px;
      display: none;
      flex-direction: column;
      gap: 6px;
      padding: 8px;
      border-radius: 10px;
      border: 1px solid var(--border);
      background: var(--surface);
      box-shadow: var(--shadow);
      z-index: 12;
    }
    .cabinet-more[open] .cabinet-more__menu {
      display: flex;
    }
    .cabinet-more__menu .btn {
      width: 100%;
      justify-content: flex-start;
      margin: 0;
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
      border: 1px solid var(--border);
      background: var(--card-bg);
      box-shadow: inset 0 0 0 1px var(--panel-header-border);
    }
    .cabinet-section--olt {
      background: var(--surface);
    }
    .cabinet-section--onu {
      background: rgba(251, 146, 60, 0.08);
    }
    .cabinet-section--cable {
      background: rgba(14, 116, 144, 0.08);
    }
    .cabinet-section--layers .cabinet-section__body {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 12px;
      align-items: stretch;
    }
    .cabinet-layer-column {
      min-height: 120px;
      height: 100%;
      display: flex;
      flex-direction: column;
      gap: 12px;
      border: 1px dashed transparent;
      border-radius: 14px;
      padding: 2px;
      transition: border-color 0.16s ease, background 0.16s ease, box-shadow 0.16s ease;
    }
    .cabinet-layer-column.is-layer-drop-over {
      border-color: rgba(37, 99, 235, 0.5);
      background: rgba(37, 99, 235, 0.06);
      box-shadow: inset 0 0 0 1px rgba(37, 99, 235, 0.2);
    }
    .cabinet-section--layers .cabinet-section__body > .small {
      display: block;
      grid-column: 1 / -1;
      width: 100%;
      margin: 0 0 12px;
      break-inside: avoid;
    }
    .cabinet-section--layers .cabinet-card .cabinet-card__head {
      cursor: grab;
    }
    .cabinet-section--layers .cabinet-card {
      width: 100%;
      margin: 0;
    }
    .cabinet-section__head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }
    .cabinet-section__controls {
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }
    .cabinet-section__toggle,
    .cabinet-card__collapse {
      background: var(--chip-bg);
      color: var(--text);
      border-color: var(--border);
    }
    .cabinet-section.is-collapsed .cabinet-section__body {
      display: none;
    }
    .cabinet-section.is-collapsed .cabinet-section__toggle svg {
      transform: rotate(-90deg);
    }
    .cabinet-section__head h3 {
      margin: 0;
      font-size: 12px;
      color: var(--text);
      letter-spacing: 0.6px;
      text-transform: uppercase;
    }
    .cabinet-card {
      background: var(--card-bg);
      border: 1px solid var(--border);
      border-radius: 16px;
      padding: 14px;
      box-shadow: var(--shadow-soft);
    }
    .cabinet-card.is-pinned {
      border-color: rgba(37, 99, 235, 0.6);
      box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.18), var(--shadow-soft);
    }
    .cabinet-card.is-jump-target {
      border-color: rgba(37, 99, 235, 0.6);
      box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.18), var(--shadow-soft);
    }
    .cabinet-card--olt {
      background: var(--card-bg);
    }
    .cabinet-card--onu {
      background: var(--card-bg);
    }
    .cabinet-card--cable {
      background: var(--surface);
      border-color: var(--border);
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
      color: var(--text);
      margin-bottom: 4px;
      font-family: "Sora", sans-serif;
    }
    .cable-trace {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
      align-items: center;
      font-size: 11px;
      color: var(--muted);
    }
    .cable-trace__item {
      background: rgba(255, 255, 255, 0.9);
      border: 1px solid rgba(148, 163, 184, 0.5);
      border-radius: 999px;
      padding: 2px 8px;
      font-size: 11px;
      font-weight: 600;
      color: var(--text);
      cursor: pointer;
      transition: border-color 120ms ease, box-shadow 120ms ease;
    }
    .cable-trace__item:hover {
      border-color: rgba(15, 118, 110, 0.6);
      box-shadow: 0 0 0 2px rgba(15, 118, 110, 0.15);
    }
    .cable-trace__sep {
      color: #94a3b8;
      font-weight: 600;
    }
    .cable-trace__empty {
      color: #94a3b8;
    }
    .cabinet-card__stats {
      font-size: 9px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      color: var(--chip-text);
      padding: 4px 10px;
      border-radius: 999px;
      background: var(--chip-bg);
      border: 1px solid var(--border);
      white-space: nowrap;
    }
    .cabinet-card__hint {
      font-size: 11px;
      color: var(--muted);
      margin-bottom: 10px;
    }
    .cabinet-card__body {
      display: flex;
      flex-direction: column;
      gap: 10px;
    }
    .splitter-customers {
      margin-top: 10px;
      border: 1px solid var(--border);
      border-radius: 12px;
      background: var(--card-bg);
      padding: 10px;
      display: flex;
      flex-direction: column;
      gap: 8px;
    }
    .splitter-customers__head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      flex-wrap: wrap;
    }
    .splitter-customers__controls {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
    }
    .splitter-customers__title {
      font-size: 10px;
      letter-spacing: 0.5px;
      text-transform: uppercase;
      color: var(--muted);
      font-weight: 700;
    }
    .splitter-customers__stats {
      display: flex;
      align-items: center;
      gap: 6px;
      flex-wrap: wrap;
    }
    .splitter-customers__stat {
      font-size: 10px;
      font-weight: 700;
      border-radius: 999px;
      padding: 3px 8px;
      border: 1px solid var(--border);
      background: var(--chip-bg);
      color: var(--chip-text);
    }
    .splitter-customers__stat--assigned {
      border-color: rgba(16, 185, 129, 0.35);
      background: rgba(16, 185, 129, 0.12);
      color: #065f46;
    }
    .splitter-customers__stat--empty {
      border-color: rgba(148, 163, 184, 0.4);
      background: rgba(148, 163, 184, 0.12);
      color: #475569;
    }
    .splitter-customers__grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
      gap: 8px;
    }
    .splitter-customers.is-collapsed .splitter-customers__grid {
      display: none;
    }
    .splitter-customers.is-collapsed .splitter-customers__toggle svg {
      transform: rotate(-90deg);
    }
    .splitter-customer-card {
      border: 1px solid var(--border);
      border-radius: 10px;
      background: var(--surface);
      padding: 8px;
      display: flex;
      flex-direction: column;
      gap: 4px;
      min-width: 0;
    }
    .splitter-customer-card--assigned {
      border-color: rgba(16, 185, 129, 0.36);
      box-shadow: inset 0 0 0 1px rgba(16, 185, 129, 0.12);
      background: rgba(16, 185, 129, 0.06);
    }
    .splitter-customer-card--empty {
      border-style: dashed;
      background: rgba(148, 163, 184, 0.08);
    }
    .splitter-customer-card__top {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 6px;
    }
    .splitter-customer-card__port {
      font-size: 10px;
      letter-spacing: 0.4px;
      text-transform: uppercase;
      color: var(--muted);
      font-weight: 700;
    }
    .splitter-customer-card__status {
      font-size: 9px;
      border-radius: 999px;
      padding: 2px 6px;
      border: 1px solid var(--border);
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      white-space: nowrap;
    }
    .splitter-customer-card__status--active {
      border-color: rgba(16, 185, 129, 0.4);
      color: #047857;
      background: rgba(16, 185, 129, 0.12);
    }
    .splitter-customer-card__status--suspended {
      border-color: rgba(217, 119, 6, 0.45);
      color: #92400e;
      background: rgba(245, 158, 11, 0.14);
    }
    .splitter-customer-card__status--inactive,
    .splitter-customer-card__status--unknown {
      border-color: rgba(148, 163, 184, 0.45);
      color: #475569;
      background: rgba(148, 163, 184, 0.14);
    }
    .splitter-customer-card__status--empty {
      border-color: rgba(148, 163, 184, 0.4);
      color: #64748b;
      background: rgba(148, 163, 184, 0.12);
    }
    .splitter-customer-card__identity {
      font-size: 13px;
      font-weight: 700;
      color: var(--text);
      line-height: 1.2;
      overflow-wrap: anywhere;
    }
    .splitter-customer-card__identity--muted {
      color: var(--muted);
      font-weight: 600;
    }
    .splitter-customer-card__sub {
      font-size: 10px;
      color: var(--muted);
      line-height: 1.3;
      overflow-wrap: anywhere;
    }
    .cabinet-grid--single {
      grid-template-columns: minmax(0, 1fr);
    }
    .cabinet-card--closure {
      background: var(--surface);
      border-color: var(--border);
    }
    .cabinet-card--closure .panel-strip { cursor: default; }
    .cabinet-closure__scope {
      border-color: var(--border);
      background: var(--surface);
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
    .closure-core-views {
      display: grid;
      gap: 10px;
    }
    .closure-core-tabs {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      padding: 6px;
      border-radius: 12px;
      border: 1px solid var(--border);
      background: var(--surface);
    }
    .closure-core-tabs__btn {
      width: auto;
      margin: 0;
      border: 1px solid var(--border);
      border-radius: 999px;
      padding: 6px 10px;
      background: var(--card-bg);
      color: var(--muted);
      font-size: 11px;
      font-weight: 600;
      letter-spacing: 0.2px;
      cursor: pointer;
      transition: background-color 120ms ease, color 120ms ease, border-color 120ms ease;
    }
    .closure-core-tabs__btn.is-active {
      background: rgba(15, 118, 110, 0.14);
      border-color: rgba(15, 118, 110, 0.42);
      color: #0f766e;
    }
    .closure-core-views__list {
      display: grid;
      gap: 8px;
    }
    .closure-core-row {
      display: grid;
      grid-template-columns: auto minmax(0, 1fr);
      gap: 10px;
      align-items: start;
      border: 1px solid var(--border);
      border-radius: 12px;
      background: var(--card-bg);
      padding: 10px;
      box-shadow: var(--shadow-soft);
    }
    .closure-core-row[hidden] {
      display: none !important;
    }
    .closure-core-row__port {
      display: flex;
      align-items: flex-start;
      justify-content: center;
      min-width: 44px;
    }
    .closure-core-row__body {
      display: grid;
      gap: 4px;
      min-width: 0;
    }
    .closure-core-row__top {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
    }
    .closure-core-row__tokens {
      display: inline-flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 6px;
      min-width: 0;
    }
    .closure-core-row__badges {
      display: inline-flex;
      flex-wrap: wrap;
      gap: 6px;
      justify-content: flex-end;
    }
    .closure-core-status {
      display: inline-flex;
      align-items: center;
      border: 1px solid var(--border);
      border-radius: 999px;
      background: var(--surface);
      color: var(--muted);
      padding: 3px 8px;
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.35px;
      font-weight: 700;
    }
    .closure-core-status--spliced {
      border-color: rgba(59, 130, 246, 0.38);
      color: #1d4ed8;
      background: rgba(59, 130, 246, 0.14);
    }
    .closure-core-status--split {
      border-color: rgba(245, 158, 11, 0.42);
      color: #92400e;
      background: rgba(245, 158, 11, 0.16);
    }
    .closure-core-status--empty {
      border-color: rgba(148, 163, 184, 0.45);
      color: #475569;
      background: rgba(148, 163, 184, 0.16);
    }
    .closure-core-views__empty {
      margin-top: 2px;
      padding: 6px 2px;
    }
    .closure-core-views__empty[hidden] {
      display: none !important;
    }
    .splice-studio {
      display: flex;
      flex-direction: column;
      gap: 10px;
    }
    .splice-studio .form-card {
      display: flex;
      flex-direction: column;
      gap: 10px;
    }
    .splice-studio__stats {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
    }
    .splice-studio__body {
      display: grid;
      gap: 10px;
    }
    .splice-studio__tube {
      border: 1px solid var(--border);
      border-radius: 12px;
      background: var(--surface);
      padding: 8px 10px;
    }
    .splice-studio__tube-summary {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      cursor: pointer;
      list-style: none;
    }
    .splice-studio__tube-summary::-webkit-details-marker { display: none; }
    .splice-studio__tube-title {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      min-width: 0;
    }
    .splice-studio__tube-cable {
      font-size: 12px;
      font-weight: 700;
      color: var(--text);
      letter-spacing: 0.2px;
    }
    .splice-studio__rows {
      display: grid;
      gap: 8px;
      margin-top: 8px;
    }
    .splice-studio__row {
      display: grid;
      grid-template-columns: minmax(0, 160px) minmax(0, 1fr);
      gap: 10px;
      align-items: start;
      border: 1px solid var(--border);
      border-radius: 10px;
      background: var(--card-bg);
      padding: 8px 10px;
    }
    .splice-studio__row.is-open {
      border-style: dashed;
      background: rgba(148, 163, 184, 0.08);
    }
    .splice-studio__source {
      display: flex;
      align-items: center;
      min-height: 28px;
      font-weight: 600;
    }
    .splice-studio__targets {
      display: grid;
      gap: 6px;
    }
    .splice-studio__peer {
      --splice-link-color: #64748b;
      border-left: 3px solid var(--splice-link-color);
      border-radius: 8px;
      background: rgba(148, 163, 184, 0.12);
      padding: 6px 8px;
      display: grid;
      gap: 3px;
    }
    .splice-studio__peer--open {
      border-left-color: #94a3b8;
      background: rgba(148, 163, 184, 0.08);
    }
    .splice-studio__peer-main {
      display: inline-flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 8px;
      font-size: 11px;
      font-weight: 600;
      color: var(--text);
    }
    .splice-studio__peer-pill {
      display: inline-flex;
      align-items: center;
      border: 1px solid var(--border);
      border-radius: 999px;
      background: var(--surface);
      color: var(--text);
      padding: 3px 8px;
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.25px;
      font-weight: 700;
    }
    .splice-studio__peer-meta {
      font-size: 10px;
      color: var(--muted);
      letter-spacing: 0.2px;
    }
    .splice-studio__peer-note {
      font-size: 10px;
      color: var(--text);
      opacity: 0.86;
    }
    .cabinet-fiber-group {
      background: var(--surface);
      border-color: var(--border);
      --tube-color: #94a3b8;
      box-shadow: inset 4px 0 0 var(--tube-color),
        inset 0 0 0 1px rgba(15, 23, 42, 0.08);
    }
    .cabinet-fiber-group.is-pinned {
      position: sticky;
      top: 8px;
      z-index: 6;
      border-color: rgba(37, 99, 235, 0.6);
      box-shadow: inset 4px 0 0 var(--tube-color),
        inset 0 0 0 1px rgba(15, 23, 42, 0.08),
        0 0 0 2px rgba(37, 99, 235, 0.18);
    }
    .cabinet-fiber-group--cable {
      background: var(--surface);
    }
    .cabinet-fiber-group.is-tube-splice-source {
      border-color: rgba(37, 99, 235, 0.62);
      box-shadow: inset 4px 0 0 var(--tube-color),
        inset 0 0 0 1px rgba(15, 23, 42, 0.08),
        0 0 0 2px rgba(37, 99, 235, 0.2);
    }
    .cabinet-fiber-group.is-tube-splice-drop {
      border-color: rgba(16, 185, 129, 0.7);
      box-shadow: inset 4px 0 0 var(--tube-color),
        inset 0 0 0 1px rgba(15, 23, 42, 0.08),
        0 0 0 2px rgba(16, 185, 129, 0.2);
    }
    .tube-splice-drag-handle {
      min-width: 34px;
      height: 30px;
      font-size: 10px;
      font-weight: 700;
      letter-spacing: 0.4px;
      cursor: grab;
      user-select: none;
    }
    .tube-splice-drag-handle:active {
      cursor: grabbing;
    }
    .fiber-grid {
      grid-template-columns: repeat(auto-fit, minmax(34px, 1fr));
      gap: 10px;
    }
    .panel-strip--fiber {
      background: linear-gradient(90deg, #0f172a, #1f2937);
      color: #e2e8f0;
    }
    .panel-strip--fiber .fiber-token {
      color: #f8fafc;
    }
    .panel-strip--fiber .fiber-token__dot {
      box-shadow: 0 0 0 2px rgba(248, 250, 252, 0.24);
    }
    .cabinet-form {
      display: none;
      flex-direction: column;
      gap: 10px;
      padding: 12px;
      border-radius: 14px;
      border: 1px dashed var(--border);
      background: var(--surface);
      box-shadow: inset 0 0 0 1px var(--panel-header-border);
    }
    .cabinet-form.is-open { display: flex; }
    .cabinet-form__title {
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      color: var(--muted);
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
      background: var(--btn-ghost-bg);
      border-color: var(--btn-ghost-border);
      color: var(--btn-ghost-text);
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
      .cabinet-workspace {
        grid-template-columns: 1fr;
        transition: none;
      }
      .cabinet-workspace__tools {
        position: static;
        max-height: none;
        overflow: visible;
        padding-right: 0;
      }
      .cabinet-workspace__tools-content {
        overflow: visible;
        padding-right: 0;
      }
      .cabinet-workspace.is-connect-collapsed .cabinet-connect-sidebar__toggle {
        justify-content: flex-start;
        padding: 10px 12px;
      }
      .cabinet-workspace.is-connect-collapsed .cabinet-connect-sidebar__toggle-label {
        width: auto;
        opacity: 1;
      }
      .cabinet-view-actions {
        justify-content: flex-start;
      }
      .cabinet-grid { grid-template-columns: 1fr; }
      .cabinet-section--layers .cabinet-section__body {
        grid-template-columns: 1fr;
      }
      .cabinet-layer-column {
        min-height: 0;
      }
      .cabinet-closure__sections { grid-template-columns: 1fr; }
      .closure-core-row { grid-template-columns: 1fr; }
      .closure-core-row__port {
        justify-content: flex-start;
      }
      .closure-core-row__top {
        align-items: flex-start;
      }
      .splice-studio__row { grid-template-columns: 1fr; }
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
      border: 1px solid var(--border);
      border-radius: 14px;
      padding: 10px 12px;
      background: var(--card-bg);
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
      color: var(--text);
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
      border: 1px solid var(--border);
      background: var(--card-bg);
      color: var(--muted);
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
    .fiber-token {
      --token-color: #94a3b8;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      min-width: 0;
      font-size: 11px;
      font-weight: 600;
      letter-spacing: 0.2px;
      color: var(--text);
      text-transform: none;
    }
    .fiber-token__dot {
      width: 9px;
      height: 9px;
      border-radius: 999px;
      background: var(--token-color);
      box-shadow: 0 0 0 2px rgba(15, 23, 42, 0.14);
      flex: 0 0 auto;
    }
    .fiber-token__text {
      min-width: 0;
      white-space: nowrap;
    }
    .fiber-token__name {
      font-size: 10px;
      font-weight: 500;
      color: var(--muted);
      text-transform: uppercase;
      letter-spacing: 0.35px;
      white-space: nowrap;
    }
    .fiber-token--compact .fiber-token__name {
      display: none;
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
      border: 1px solid var(--border);
      background: var(--card-bg);
      border-radius: 999px;
      padding: 4px 8px;
      font-size: 10px;
      color: var(--text);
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
    .closure-item { border:1px solid var(--border); border-radius:8px; padding:8px; margin:8px 0; background: var(--card-bg); }
    .closure-actions { display:flex; gap:6px; flex-wrap:wrap; margin:6px 0; }
    .splitter-item { border:1px dashed var(--border); border-radius:8px; padding:8px; margin:8px 0; background: var(--card-bg); }
    .splitter-title { font-size:12px; color:var(--muted); margin-bottom:6px; }
    .trace-list { margin:6px 0 10px 18px; padding:0; }
    .trace-item { margin:4px 0; font-size:12px; color:var(--text); }
    .trace-link {
      background: none;
      border: 0;
      padding: 0;
      font-size: 12px;
      color: var(--text);
      text-align: left;
      cursor: pointer;
    }
    .trace-link:hover { color: #1d4ed8; }
    #trace { margin-top: 10px; }
    .trace-edges {
      display: grid;
      gap: 10px;
      margin-top: 6px;
    }
    .trace-edge {
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 10px 12px;
      background: var(--card-bg);
    }
    .trace-edge__line {
      display: flex;
      align-items: center;
      gap: 6px;
      flex-wrap: wrap;
      font-size: 12px;
    }
    .trace-edge__node { font-weight: 600; color: var(--text); }
    .trace-edge__arrow { color: var(--muted); }
    .trace-edge__meta {
      display: flex;
      gap: 6px;
      flex-wrap: wrap;
      align-items: center;
      margin-top: 6px;
    }
    .trace-edge__note { font-size: 11px; color: var(--muted); }
    .trace-tree {
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 10px 12px;
      background: var(--card-bg);
      margin-top: 6px;
    }
    .trace-tree ul {
      list-style: none;
      margin: 6px 0 0 14px;
      padding: 0;
      border-left: 1px dashed var(--border);
    }
    .trace-tree > ul {
      margin-left: 0;
      border-left: 0;
    }
    .trace-tree li {
      margin: 8px 0;
      padding-left: 10px;
      position: relative;
    }
    .trace-tree li::before {
      content: "";
      position: absolute;
      left: -14px;
      top: 12px;
      width: 10px;
      height: 1px;
      background: var(--border);
    }
    .trace-tree__node {
      display: grid;
      gap: 6px;
      padding: 6px 8px;
      border-radius: 10px;
      background: rgba(148, 163, 184, 0.12);
    }
    .trace-tree__label { font-size: 12px; font-weight: 600; }
    .trace-tree__meta {
      display: flex;
      gap: 6px;
      flex-wrap: wrap;
      align-items: center;
    }
    .trace-panel {
      display: grid;
      gap: 12px;
      padding: 12px;
      border-radius: 16px;
      border: 1px solid var(--border);
      background: var(--card-bg);
      box-shadow: var(--shadow-soft);
    }
    .trace-panel__head {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
    }
    .trace-panel__actions {
      display: flex;
      gap: 8px;
      align-items: center;
    }
    .trace-panel__title {
      font-size: 14px;
      font-weight: 700;
      color: var(--text);
    }
    .trace-panel__subtitle {
      font-size: 11px;
      color: var(--muted);
      margin-top: 2px;
    }
    .trace-summary {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
    }
    .trace-summary__chip {
      font-size: 10px;
      padding: 4px 8px;
      border-radius: 999px;
      border: 1px solid var(--border);
      background: var(--chip-bg);
      color: var(--text);
      font-weight: 600;
    }
    .trace-panel__grid {
      display: grid;
      grid-template-columns: minmax(0, 1fr) minmax(0, 0.9fr);
      gap: 12px;
      align-items: start;
    }
    .trace-section {
      display: grid;
      gap: 8px;
    }
    .trace-section__title {
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      color: var(--muted);
      font-weight: 600;
    }
    .trace-timeline {
      display: grid;
      gap: 10px;
    }
    .trace-card {
      border: 1px solid var(--border);
      border-left: 3px solid transparent;
      border-radius: 12px;
      padding: 10px 12px;
      background: var(--surface);
      box-shadow: var(--shadow-soft);
      display: grid;
      gap: 6px;
    }
    .trace-card--link { border-left-color: #94a3b8; }
    .trace-card--split { border-left-color: #f59e0b; }
    .trace-card--splice { border-left-color: #2563eb; }
    .trace-card--patch { border-left-color: #10b981; }
    .trace-card--terminate { border-left-color: #ef4444; }
    .trace-card--cable_end { border-left-color: #6366f1; }
    .trace-card__line {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
      font-size: 12px;
    }
    .trace-card__node { font-weight: 600; color: var(--text); }
    .trace-card__arrow { color: var(--muted); font-weight: 600; }
    .trace-card__meta {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
      align-items: center;
    }
    .trace-meter {
      height: 6px;
      background: rgba(148, 163, 184, 0.25);
      border-radius: 999px;
      overflow: hidden;
    }
    .trace-meter__fill {
      height: 100%;
      width: calc(var(--trace-percent, 0) * 1%);
      background: linear-gradient(90deg, #2563eb, #22c55e);
    }
    .trace-nodes {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
    }
    .trace-node-chip {
      border: 1px solid var(--border);
      background: var(--chip-bg);
      color: var(--text);
      font-size: 11px;
      padding: 6px 10px;
      border-radius: 999px;
      cursor: pointer;
      font-weight: 600;
    }
    .trace-node-chip:hover {
      border-color: rgba(37, 99, 235, 0.6);
      color: #1d4ed8;
    }
    .trace-studio {
      position: fixed;
      right: 20px;
      bottom: 20px;
      width: min(440px, 92vw);
      max-height: 72vh;
      z-index: 65;
      display: none;
    }
    .trace-studio.is-open { display: block; }
    .trace-studio.trace-studio--docked {
      position: static;
      right: auto;
      bottom: auto;
      width: 100%;
      max-height: none;
      z-index: auto;
      display: block;
      margin-bottom: 12px;
    }
    .trace-studio__panel {
      border-radius: 18px;
      background: linear-gradient(180deg, var(--panel-bg), var(--surface));
      border: 1px solid var(--border);
      box-shadow: var(--shadow-strong);
      display: flex;
      flex-direction: column;
      max-height: 72vh;
      overflow: hidden;
    }
    .trace-studio.trace-studio--docked .trace-studio__panel {
      max-height: none;
    }
    .trace-studio__header {
      padding: 14px 16px;
      border-bottom: 1px solid var(--border);
      display: grid;
      gap: 8px;
    }
    .trace-studio__eyebrow {
      font-size: 11px;
      letter-spacing: 0.4px;
      text-transform: uppercase;
      color: var(--muted);
      font-weight: 600;
    }
    .trace-studio__title {
      font-size: 16px;
      font-weight: 700;
      color: var(--text);
    }
    .trace-studio__subtitle {
      font-size: 12px;
      color: var(--muted);
    }
    .trace-studio__actions {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
    }
    .trace-studio .btn.btn-sm {
      padding: 6px 10px;
      font-size: 11px;
      line-height: 1.1;
    }
    .trace-studio__summary {
      padding: 0 16px 12px;
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
    }
    .trace-studio__body {
      padding: 0 16px 16px;
      overflow: auto;
    }
    .trace-studio__timeline {
      display: grid;
      gap: 12px;
    }
    .trace-studio__step {
      display: grid;
      grid-template-columns: 26px minmax(0, 1fr);
      gap: 12px;
      padding: 12px 14px;
      border-radius: 14px;
      border: 1px solid var(--border);
      background: var(--surface);
      box-shadow: var(--shadow-soft);
      border-left: 4px solid transparent;
      cursor: pointer;
    }
    .trace-studio__index {
      width: 26px;
      height: 26px;
      border-radius: 999px;
      background: var(--chip-bg);
      color: var(--text);
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 11px;
      font-weight: 700;
    }
    .trace-studio__step-title {
      font-size: 13px;
      font-weight: 700;
      color: var(--text);
    }
    .trace-studio__action {
      font-size: 12px;
      color: var(--muted);
      margin-top: 4px;
    }
    .trace-studio__from {
      font-size: 11px;
      color: var(--muted);
      margin-top: 6px;
    }
    .trace-studio__step--split { border-left-color: #f59e0b; }
    .trace-studio__step--splice { border-left-color: #2563eb; }
    .trace-studio__step--patch { border-left-color: #10b981; }
    .trace-studio__step--terminate { border-left-color: #ef4444; }
    .trace-studio__step--cable_end { border-left-color: #6366f1; }
    .trace-studio__step--start { border-left-color: #0f172a; }
    .trace-journey {
      display: grid;
      gap: 12px;
    }
    .trace-journey__node {
      display: grid;
      grid-template-columns: 42px minmax(0, 1fr) auto;
      align-items: center;
      gap: 12px;
      padding: 12px 14px;
      border-radius: 14px;
      border: 1px solid var(--border);
      background: var(--surface);
      box-shadow: var(--shadow-soft);
      border-left: 4px solid transparent;
      cursor: pointer;
    }
    .trace-journey__node--split { border-left-color: #f59e0b; }
    .trace-journey__node--splice { border-left-color: #2563eb; }
    .trace-journey__node--patch { border-left-color: #10b981; }
    .trace-journey__node--terminate { border-left-color: #ef4444; }
    .trace-journey__node--cable_end { border-left-color: #6366f1; }
    .trace-journey__node--start { border-left-color: #0f172a; }
    .trace-journey__icon {
      width: 36px;
      height: 36px;
      border-radius: 12px;
      border: 1px solid var(--border);
      background: var(--chip-bg);
      color: var(--text);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 11px;
      font-weight: 700;
      letter-spacing: 0.4px;
      text-transform: uppercase;
    }
    .trace-journey__title {
      font-size: 13px;
      font-weight: 700;
      color: var(--text);
    }
    .trace-journey__meta {
      font-size: 11px;
      color: var(--muted);
      margin-top: 2px;
    }
    .trace-journey__action {
      font-size: 11px;
      color: var(--muted);
      margin-top: 6px;
    }
    .trace-journey__chip {
      font-size: 10px;
      font-weight: 600;
      padding: 4px 8px;
      border-radius: 999px;
      border: 1px solid var(--border);
      color: var(--muted);
      background: var(--chip-bg);
      white-space: nowrap;
    }
    .trace-journey__link {
      display: grid;
      grid-template-columns: 16px minmax(0, 1fr);
      gap: 10px;
      align-items: center;
      padding: 0 10px 0 52px;
    }
    .trace-journey__link-body {
      display: grid;
      gap: 2px;
    }
    .trace-journey__link-dot {
      width: 12px;
      height: 12px;
      border-radius: 999px;
      background: var(--link-color, #94a3b8);
      box-shadow: 0 0 0 4px rgba(148, 163, 184, 0.18);
    }
    .trace-journey__link-title {
      font-size: 11px;
      font-weight: 700;
      color: var(--text);
    }
    .trace-journey__link-note {
      font-size: 10px;
      color: var(--muted);
      margin-top: 2px;
    }
    @media (max-width: 980px) {
      .trace-studio {
        right: 12px;
        bottom: 12px;
        max-height: 78vh;
      }
    }
    .splitter-output-list {
      display: grid;
      gap: 8px;
      margin: 10px 0;
    }
    .splitter-output-row {
      display: grid;
      grid-template-columns: 64px minmax(0, 1fr) 110px;
      gap: 8px;
      align-items: center;
    }
    .splitter-route-row {
      display: grid;
      grid-template-columns: 88px minmax(0, 1fr) 64px 72px;
      gap: 8px;
      align-items: center;
    }
    .splitter-route-chip {
      border: 1px solid var(--tool-btn-border);
      background: var(--tool-btn-bg);
      padding: 8px 10px;
      border-radius: 12px;
      font-size: 12px;
      font-weight: 700;
      cursor: grab;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      box-shadow: var(--shadow-soft);
    }
    .splitter-route-chip:active { cursor: grabbing; }
    .splitter-route-chip.is-disabled {
      opacity: 0.5;
      cursor: not-allowed;
      box-shadow: none;
    }
    .splitter-route-dest {
      font-size: 12px;
      color: var(--muted);
      padding: 8px 10px;
      border-radius: 10px;
      border: 1px dashed var(--border);
      background: color-mix(in srgb, var(--panel-bg) 55%, transparent);
    }
    .splitter-route-dest.is-set {
      border-style: solid;
      color: var(--text);
      background: var(--card-bg);
    }
    .splitter-route-percent {
      width: 100%;
      border: 1px solid var(--border);
      background: var(--panel-bg);
      padding: 6px 8px;
      border-radius: 10px;
      font-size: 12px;
      text-align: center;
    }
    .splitter-route-percent:disabled {
      opacity: 0.6;
      cursor: not-allowed;
    }
    .splitter-route-clear.btn {
      padding: 6px 10px;
      font-size: 11px;
    }
    .splitter-output-label {
      font-size: 11px;
      font-weight: 600;
      color: var(--muted);
      text-transform: uppercase;
      letter-spacing: 0.4px;
    }
    .form-hint.is-warning { color: #b91c1c; }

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
      border: 1px dashed var(--border);
      background: var(--surface);
    }
    .continue-core-picker {
      display: grid;
      gap: 8px;
      padding: 10px;
      border-radius: 12px;
      border: 1px solid var(--border);
      background: var(--card-bg);
      box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.04);
    }
    .continue-core-picker__toolbar {
      display: grid;
      gap: 8px;
    }
    .continue-core-picker__toolbar input {
      margin: 0;
    }
    .continue-core-picker__actions {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
    }
    .continue-core-picker__count {
      justify-self: start;
      font-size: 10px;
      padding: 4px 8px;
    }
    .continue-core-picker__list {
      display: grid;
      gap: 8px;
      max-height: 320px;
      overflow: auto;
      padding-right: 4px;
    }
    .continue-core-picker__tube {
      border: 1px solid var(--border);
      border-radius: 12px;
      background: var(--surface);
      padding: 8px;
    }
    .continue-core-picker__tube[open] {
      border-color: rgba(37, 99, 235, 0.35);
    }
    .continue-core-picker__tube-summary {
      display: flex;
      align-items: center;
      gap: 8px;
      cursor: pointer;
      list-style: none;
    }
    .continue-core-picker__tube-summary::-webkit-details-marker { display: none; }
    .continue-core-picker__tube-title {
      min-width: 0;
      flex: 1;
      display: inline-flex;
      align-items: center;
    }
    .continue-core-picker__tube-meta,
    .continue-core-picker__tube-count {
      font-size: 10px;
      color: var(--muted);
      border: 1px solid var(--border);
      border-radius: 999px;
      padding: 2px 8px;
      background: var(--card-bg);
      white-space: nowrap;
    }
    .continue-core-picker__tube-count {
      color: var(--chip-text);
      background: var(--chip-bg);
    }
    .continue-core-picker__tube-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
      margin-top: 8px;
      margin-bottom: 8px;
    }
    .continue-core-picker__tube-list {
      display: grid;
      gap: 6px;
    }
    .continue-core-picker__item {
      display: flex;
      align-items: center;
      gap: 8px;
      padding: 7px 8px;
      border-radius: 10px;
      border: 1px solid rgba(148, 163, 184, 0.35);
      background: var(--card-bg);
      cursor: pointer;
    }
    .continue-core-picker__item:hover {
      border-color: rgba(37, 99, 235, 0.45);
      box-shadow: 0 0 0 1px rgba(37, 99, 235, 0.14);
    }
    .continue-core-picker__item input {
      width: auto;
      margin: 0;
      accent-color: var(--accent-2);
    }
    .continue-core-picker__item-token {
      display: inline-flex;
      align-items: center;
      min-width: 0;
    }
    .continue-core-picker__item--locked {
      cursor: default;
      align-items: flex-start;
      background: linear-gradient(180deg, rgba(255, 255, 255, 0.98), rgba(241, 245, 249, 0.96));
      border-color: rgba(148, 163, 184, 0.45);
    }
    .continue-core-picker__item--locked:hover {
      border-color: rgba(148, 163, 184, 0.45);
      box-shadow: none;
    }
    .continue-policy {
      display: grid;
      gap: 10px;
      padding: 12px;
      border: 1px solid var(--border);
      border-radius: 14px;
      background: linear-gradient(180deg, rgba(255, 255, 255, 0.98), rgba(241, 245, 249, 0.96));
      box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.04);
    }
    .continue-policy__stats {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
    }
    .continue-policy__list {
      max-height: 240px;
    }
    .continue-policy__empty {
      color: var(--muted);
    }
    .continue-policy__reason {
      min-width: 0;
      flex: 1;
      font-size: 11px;
      line-height: 1.45;
      color: var(--muted);
    }
    .continue-route-choice {
      display: grid;
      gap: 10px;
    }
    .continue-route-choice__summary {
      display: grid;
      gap: 10px;
      padding: 12px;
      border: 1px solid var(--border);
      border-radius: 14px;
      background: linear-gradient(180deg, rgba(255, 255, 255, 0.98), rgba(241, 245, 249, 0.96));
      box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.04);
    }
    .continue-route-choice__meta {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
    }
    .continue-route-choice__option {
      display: grid;
      grid-template-columns: auto minmax(0, 1fr);
      gap: 10px;
      align-items: start;
      padding: 12px;
      border: 1px solid rgba(148, 163, 184, 0.35);
      border-radius: 14px;
      background: var(--card-bg);
      cursor: pointer;
      transition: border-color 140ms ease, box-shadow 140ms ease, transform 140ms ease;
    }
    .continue-route-choice__option:hover {
      border-color: rgba(37, 99, 235, 0.45);
      box-shadow: 0 0 0 1px rgba(37, 99, 235, 0.12);
      transform: translateY(-1px);
    }
    .continue-route-choice__option:has(input:checked) {
      border-color: rgba(37, 99, 235, 0.55);
      box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.16);
      background: linear-gradient(180deg, rgba(255, 255, 255, 0.99), rgba(239, 246, 255, 0.98));
    }
    .continue-route-choice__option input {
      width: auto;
      margin: 2px 0 0;
      accent-color: var(--accent-2);
    }
    .continue-route-choice__content {
      min-width: 0;
      display: grid;
      gap: 6px;
    }
    .continue-route-choice__head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      flex-wrap: wrap;
    }
    .continue-route-choice__title {
      font-family: var(--font-heading);
      font-size: 12px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      color: var(--text);
    }
    .continue-route-choice__hint {
      font-size: 12px;
      line-height: 1.5;
      color: var(--muted);
    }
    .continue-tube-map {
      display: grid;
      gap: 10px;
      padding: 10px;
      border: 1px solid var(--border);
      border-radius: 12px;
      background: var(--card-bg);
      box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.04);
    }
    .continue-tube-map__actions {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
    }
    .continue-tube-map__list {
      display: grid;
      gap: 8px;
    }
    .continue-tube-map__row {
      display: grid;
      grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto;
      gap: 10px;
      align-items: end;
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 8px;
      background: var(--surface);
    }
    .continue-tube-map__source {
      min-width: 0;
    }
    .continue-tube-map__target {
      min-width: 0;
      display: grid;
      gap: 6px;
    }
    .continue-tube-map__target .form-label {
      margin: 0;
      font-size: 10px;
      letter-spacing: 0.12em;
    }
    .continue-tube-map__target input {
      margin: 0;
    }
    .continue-tube-map__target--pair {
      align-content: start;
    }
    .continue-tube-map__pair-inputs {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 6px;
    }
    .continue-tube-map__pair-inputs input {
      margin: 0;
    }
    .continue-tube-map__preview {
      display: inline-flex;
      align-items: center;
      min-height: 34px;
      padding-bottom: 2px;
    }
    @media (max-width: 980px) {
      .continue-tube-map__row {
        grid-template-columns: 1fr;
      }
      .continue-tube-map__preview {
        padding-bottom: 0;
      }
      .continue-tube-map__pair-inputs {
        grid-template-columns: 1fr;
      }
    }
    .continue-transition-config {
      display: grid;
      gap: 10px;
    }
    .continue-transition-config__group {
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 10px;
      background: var(--card-bg);
      display: grid;
      gap: 8px;
    }
    .continue-transition-source-meta,
    .continue-transition-source-spec {
      font-size: 12px;
      color: var(--text);
      border: 1px solid var(--border);
      border-radius: 10px;
      background: var(--surface);
      padding: 8px 10px;
    }
    .continue-transition-source-spec {
      color: var(--muted);
    }
    .continue-transition-config__grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 8px;
    }
    .continue-transition-toolbar {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 8px;
    }
    .continue-transition-connected {
      font-size: 10px;
      padding: 4px 8px;
    }
    .continue-transition-board {
      position: relative;
      display: grid;
      grid-template-columns: repeat(2, minmax(320px, 1fr));
      gap: 16px;
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 10px;
      background: var(--card-bg);
      box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.04);
      overflow: visible;
    }
    .continue-transition-lines {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      pointer-events: none;
      z-index: 1;
    }
    .continue-transition-side {
      position: relative;
      z-index: 2;
      max-height: none;
      overflow: visible;
      display: grid;
      gap: 12px;
      padding-right: 4px;
      min-width: 320px;
      align-content: start;
    }
    .continue-transition-tube {
      border: 1px solid var(--border);
      border-radius: 12px;
      background: var(--surface);
      display: flex;
      flex-direction: column;
      min-height: 0;
      overflow: visible;
    }
    .continue-transition-tube.is-selected {
      border-color: rgba(37, 99, 235, 0.5);
      box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.15);
    }
    .continue-transition-tube.is-pinned {
      position: sticky;
      top: 8px;
      z-index: 4;
      max-height: min(72vh, calc(100vh - 260px));
      overflow: auto;
      overscroll-behavior: contain;
    }
    .continue-transition-tube.is-pinned .continue-transition-tube-line {
      position: sticky;
      top: 0;
      z-index: 12;
    }
    .continue-transition-tube-line {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 8px;
      padding: 8px 10px;
      color: #f8fafc;
      font-weight: 700;
      background: linear-gradient(90deg, var(--tube-color), #0f172a);
    }
    .continue-transition-tube-line[data-transition-tube-pin] {
      cursor: pointer;
      user-select: none;
    }
    .continue-transition-tube-line[data-transition-tube-pin]:hover {
      filter: brightness(1.06);
    }
    .continue-transition-tube-line[data-transition-tube-pin]:focus-visible {
      outline: 2px solid rgba(37, 99, 235, 0.65);
      outline-offset: 2px;
    }
    .continue-transition-tube-title {
      font-size: 11px;
      letter-spacing: 0.02em;
    }
    .continue-transition-tube-count {
      font-size: 10px;
      opacity: 0.9;
      white-space: nowrap;
    }
    .continue-transition-core-list {
      display: flex;
      flex-direction: column;
      gap: 8px;
      padding: 10px;
      max-height: none !important;
      overflow: visible !important;
    }
    .continue-transition-core-row {
      display: grid;
      grid-template-columns: minmax(0, 1fr) 30px;
      gap: 8px;
      align-items: center;
      min-height: 40px;
      flex: 0 0 auto;
    }
    .continue-transition-side--dest .continue-transition-core-row {
      grid-template-columns: 30px minmax(0, 1fr);
    }
    .continue-transition-side--dest .continue-transition-core-handle--dest {
      grid-column: 1;
      grid-row: 1;
      justify-self: center;
      align-self: center;
    }
    .continue-transition-side--dest .continue-transition-core-line {
      grid-column: 2;
      grid-row: 1;
    }
    .continue-transition-core-row.is-empty {
      opacity: 0.55;
    }
    .continue-transition-core-line {
      position: relative;
      display: grid;
      gap: 4px;
      align-content: center;
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 8px 10px;
      background: var(--card-bg);
      min-height: 40px;
    }
    .continue-transition-core-line::before {
      content: "";
      position: absolute;
      left: 10px;
      right: 10px;
      top: 50%;
      height: 3px;
      transform: translateY(-50%);
      border-radius: 999px;
      background: var(--core-color);
      opacity: 0.95;
      box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.35);
    }
    .continue-transition-core-text,
    .continue-transition-core-meta {
      position: relative;
      z-index: 1;
      font-size: 10px;
      background: rgba(248, 250, 252, 0.86);
      border-radius: 999px;
      padding: 1px 6px;
      white-space: normal;
      overflow-wrap: anywhere;
      max-width: 100%;
      justify-self: start;
    }
    .continue-transition-core-meta {
      color: var(--muted);
    }
    .continue-transition-core-handle {
      width: 24px;
      height: 24px;
      border-radius: 999px;
      border: 3px solid var(--accent-2);
      background: var(--card-bg);
      cursor: grab;
      padding: 0;
    }
    .continue-transition-core-handle[disabled] {
      opacity: 0.3;
      cursor: not-allowed;
    }
    .continue-transition-core-handle--dest {
      cursor: copy;
      border-color: #0f172a;
    }
    .continue-transition-core-handle.is-connected {
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.2);
    }
    .continue-transition-core-handle.is-drop-target {
      box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.28);
    }
    .continue-transition-core-handle.is-pin-blocked {
      opacity: 0.35;
      cursor: not-allowed;
      box-shadow: none;
    }
    .continue-transition-map-list {
      display: grid;
      gap: 8px;
      max-height: 260px;
      overflow: auto;
      padding-right: 4px;
    }
    .continue-transition-map-item {
      display: grid;
      grid-template-columns: minmax(0, 1fr) minmax(88px, auto);
      grid-template-areas:
        "source action"
        "dest action";
      column-gap: 10px;
      row-gap: 6px;
      align-items: start;
      border: 1px solid var(--border);
      border-radius: 10px;
      background: var(--surface);
      padding: 8px 10px;
      font-size: 11px;
    }
    .continue-transition-map-item__source,
    .continue-transition-map-item__dest {
      min-width: 0;
      white-space: normal;
      overflow-wrap: anywhere;
      line-height: 1.35;
    }
    .continue-transition-map-item__source {
      grid-area: source;
      font-weight: 600;
    }
    .continue-transition-map-item__dest {
      grid-area: dest;
      color: var(--muted);
    }
    .continue-transition-map-item__dest::before {
      content: "-> ";
      color: var(--muted);
    }
    .continue-transition-map-item__arrow {
      display: none;
    }
    .continue-transition-map-item .btn {
      grid-area: action;
      justify-self: end;
      align-self: start;
      white-space: nowrap;
      min-width: 88px;
      max-width: 100%;
    }
    #continue-transition-map-status[data-tone="danger"] {
      color: #b45309;
    }
    #continue-transition-map-status[data-tone="success"] {
      color: #047857;
    }
    @media (max-width: 980px) {
      .continue-transition-config__grid {
        grid-template-columns: 1fr;
      }
      .continue-transition-board {
        grid-template-columns: 1fr;
      }
      .continue-transition-lines {
        display: none;
      }
      .continue-transition-map-item {
        grid-template-columns: 1fr;
        grid-template-areas:
          "source"
          "dest"
          "action";
      }
      .continue-transition-map-item .btn {
        justify-self: start;
      }
    }

    .manual-hero {
      display: grid;
      gap: 10px;
    }
    .manual-hero__title { font-size: 18px; font-weight: 700; color: var(--text); }
    .manual-hero__sub { font-size: 12px; color: var(--muted); line-height: 1.6; }
    .manual-grid {
      display: grid;
      gap: 12px;
    }
    .manual-card {
      background: var(--card-bg);
      border: 1px solid var(--border);
      border-radius: 14px;
      padding: 14px;
      display: grid;
      gap: 10px;
      box-shadow: 0 12px 22px rgba(15, 23, 42, 0.08);
    }
    .manual-card__title {
      font-size: 13px;
      font-weight: 700;
      color: var(--text);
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
      color: var(--text);
    }
    .manual-step__badge {
      width: 24px;
      height: 24px;
      border-radius: 10px;
      background: var(--text);
      color: var(--panel-bg);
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
      background: var(--surface);
      border: 1px solid var(--border);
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
      background: var(--chip-bg);
      color: var(--chip-text);
      font-size: 11px;
      font-weight: 600;
      border: 1px solid var(--border);
    }
    .manual-chip code {
      background: var(--text);
      color: var(--panel-bg);
      padding: 2px 6px;
      border-radius: 6px;
      font-size: 10px;
    }
    .planner-tube {
      --tube-color: #94a3b8;
      border: 1px solid var(--border);
      border-left: 4px solid var(--tube-color);
      border-radius: 12px;
      padding: 12px;
      display: grid;
      gap: 10px;
      background: var(--card-bg);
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
      border: 1px dashed var(--border);
      background: var(--chip-bg);
      color: var(--text);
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
      color: var(--text);
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }
    .planner-tube__dot {
      width: 8px;
      height: 8px;
      border-radius: 999px;
      background: var(--tube-color, #94a3b8);
      box-shadow: 0 0 0 2px rgba(15, 23, 42, 0.2);
      flex-shrink: 0;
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
      color: var(--text);
      cursor: grab;
    }
    .planner-output:active { cursor: grabbing; }
    .planner-output__label {
      font-weight: 600;
      color: var(--text);
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }
    .planner-output__hint {
      font-size: 9px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      color: var(--muted);
      padding: 2px 6px;
      border-radius: 999px;
      border: 1px dashed var(--border);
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
    .planner-board {
      display: grid;
      grid-template-columns: minmax(180px, 0.9fr) minmax(240px, 1fr) minmax(260px, 1.1fr);
      gap: 14px;
      align-items: start;
    }
    .planner-board__title {
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      color: var(--muted);
      margin-bottom: 6px;
      font-weight: 600;
    }
    .planner-board__list {
      display: grid;
      gap: 10px;
      max-height: 520px;
      overflow: auto;
      padding-right: 4px;
    }
    .planner-tube-card {
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 10px 12px;
      background: var(--card-bg);
      display: grid;
      gap: 4px;
      text-align: left;
      cursor: pointer;
      box-shadow: var(--shadow-soft);
      border-left: 4px solid var(--tube-color, #94a3b8);
      transition: transform 0.2s ease, border-color 0.2s ease;
    }
    .planner-tube-card:hover {
      transform: translateY(-1px);
      border-color: rgba(37, 99, 235, 0.45);
    }
    .planner-tube-card.is-active {
      border-color: rgba(15, 118, 110, 0.7);
      box-shadow: 0 0 0 2px rgba(15, 118, 110, 0.18);
    }
    .planner-tube-card__title {
      font-size: 12px;
      font-weight: 700;
      color: var(--text);
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }
    .planner-tube-card__meta {
      font-size: 11px;
      color: var(--muted);
    }
    .planner-tube-card__hint {
      font-size: 11px;
      color: var(--text);
    }
    .planner-lanes {
      display: grid;
      gap: 10px;
    }
    .planner-lane {
      border: 1px dashed var(--border);
      border-radius: 14px;
      background: var(--surface);
      padding: 10px;
      display: grid;
      gap: 8px;
      min-height: 120px;
    }
    .planner-lane__head {
      font-size: 12px;
      font-weight: 600;
      color: var(--text);
    }
    .planner-lane__list {
      display: grid;
      gap: 8px;
      min-height: 60px;
    }
    .planner-lane__list.is-over {
      outline: 2px dashed rgba(37, 99, 235, 0.55);
      outline-offset: 4px;
      border-radius: 12px;
      background: rgba(37, 99, 235, 0.06);
    }
    .planner-lane__item {
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 6px 8px;
      background: var(--card-bg);
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 11px;
      color: var(--text);
      cursor: pointer;
      border-left: 3px solid var(--tube-color, #94a3b8);
    }
    .planner-lane__empty {
      font-size: 11px;
      color: var(--muted);
    }
    .planner-detail {
      display: grid;
      gap: 10px;
      max-height: 520px;
      overflow: auto;
      padding-right: 4px;
    }
    .planner-detail__empty {
      border: 1px dashed var(--border);
      border-radius: 14px;
      padding: 16px;
      font-size: 12px;
      color: var(--muted);
      background: var(--surface);
    }
    .planner-detail__empty.is-hidden { display: none; }
    .planner-tube--detail {
      display: none;
    }
    .planner-tube--detail.is-active {
      display: grid;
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
    body.map-distribute-active .map-planner {
      width: min(980px, calc(100% - 32px));
    }
    .map-planner__panel {
      background: var(--card-bg);
      border: 1px solid var(--border);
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
      background: var(--panel-header-bg);
      color: var(--text);
    }
    .map-planner__eyebrow {
      font-size: 10px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      color: var(--muted);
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
      color: var(--btn-ghost-text);
      border-color: var(--btn-ghost-border);
      background: var(--btn-ghost-bg);
    }
    .map-planner__actions .btn.btn-ghost:hover {
      color: var(--accent-2);
      border-color: rgba(15, 118, 110, 0.6);
      background: var(--btn-ghost-bg);
    }
    .map-planner__hint {
      font-size: 11px;
      color: var(--muted);
      padding: 6px 4px 0;
    }
    .map-planner__hint[data-tone="active"] { color: #0f766e; }
    .map-planner__hint[data-tone="success"] { color: #047857; }
    .map-planner__hint[data-tone="warn"] { color: #b45309; }
    .map-planner__dock {
      display: grid;
      grid-template-columns: minmax(180px, 0.8fr) minmax(240px, 1.2fr);
      gap: 12px;
    }
    .map-planner__section-title {
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      color: var(--muted);
      font-weight: 600;
      margin-bottom: 6px;
    }
    .map-planner__tray .planner-board__list,
    .map-planner__detail .planner-detail {
      max-height: 360px;
    }
    .map-planner__panel--inline .planner-detail__empty {
      margin-bottom: 8px;
    }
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
      .tool-indicator {
        top: 88px;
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
      body.panel-collapsed #app {
        grid-template-rows: minmax(0, 70vh) auto;
        grid-template-areas: "map" "rail";
      }
      body.panel-collapsed .panel {
        display: none;
      }
      body.panel-collapsed.sidebar-collapsed #app {
        grid-template-rows: minmax(0, 1fr);
        grid-template-areas: "map";
      }
      body.sidebar-collapsed #app {
        grid-template-rows: minmax(0, 58vh) minmax(0, 42vh);
        grid-template-areas: "map" "panel";
      }
      body.sidebar-collapsed .sidebar {
        display: none;
      }
      .planner-board {
        grid-template-columns: minmax(0, 1fr);
      }
      .planner-board__list,
      .planner-detail {
        max-height: none;
      }
      .map-planner__dock {
        grid-template-columns: minmax(0, 1fr);
      }
    }

    @media (max-width: 640px) {
      .tool-grid { grid-template-columns: 1fr; }
      .odf-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
      .odf-grid--splitter {
        gap: 12px 10px;
        padding: 2px 2px 10px;
      }
      .odf-grid--splitter .port--splitter {
        width: 34px;
        height: 34px;
      }
      .map-planner {
        top: auto;
        bottom: 12px;
        max-height: 55vh;
      }
      .tool-indicator {
        top: 78px;
        text-align: center;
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
  <body class="{{ !empty($cabinetStandalone) ? 'cabinet-standalone' : '' }}" data-cabinet-standalone="{{ !empty($cabinetStandalone) ? 'true' : 'false' }}" data-cabinet-site-id="{{ $cabinetSiteId ?? '' }}" data-cabinet-asset-type="{{ $cabinetAssetType ?? '' }}" data-cabinet-asset-id="{{ $cabinetAssetId ?? '' }}" data-cabinet-view="{{ $cabinetView ?? '' }}" data-splice-closure-id="{{ $spliceClosureId ?? '' }}" data-mapbox-token="{{ config('services.mapbox.token') }}">
  <svg aria-hidden="true" class="icon-sprite" style="position:absolute;width:0;height:0;overflow:hidden;">
    <symbol id="icon-squares-2x2" viewBox="0 0 24 24">
      <path d="M3.75 6C3.75 4.75736 4.75736 3.75 6 3.75H8.25C9.49264 3.75 10.5 4.75736 10.5 6V8.25C10.5 9.49264 9.49264 10.5 8.25 10.5H6C4.75736 10.5 3.75 9.49264 3.75 8.25V6Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
      <path d="M3.75 15.75C3.75 14.5074 4.75736 13.5 6 13.5H8.25C9.49264 13.5 10.5 14.5074 10.5 15.75V18C10.5 19.2426 9.49264 20.25 8.25 20.25H6C4.75736 20.25 3.75 19.2426 3.75 18V15.75Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
      <path d="M13.5 6C13.5 4.75736 14.5074 3.75 15.75 3.75H18C19.2426 3.75 20.25 4.75736 20.25 6V8.25C20.25 9.49264 19.2426 10.5 18 10.5H15.75C14.5074 10.5 13.5 9.49264 13.5 8.25V6Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
      <path d="M13.5 15.75C13.5 14.5074 14.5074 13.5 15.75 13.5H18C19.2426 13.5 20.25 14.5074 20.25 15.75V18C20.25 19.2426 19.2426 20.25 18 20.25H15.75C14.5074 20.25 13.5 19.2426 13.5 18V15.75Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-information-circle" viewBox="0 0 24 24">
      <path d="M11.25 11.25L11.2915 11.2293C11.8646 10.9427 12.5099 11.4603 12.3545 12.082L11.6455 14.918C11.4901 15.5397 12.1354 16.0573 12.7085 15.7707L12.75 15.75M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12ZM12 8.25H12.0075V8.2575H12V8.25Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-book-open" viewBox="0 0 24 24">
      <path d="M12 6.04168C10.4077 4.61656 8.30506 3.75 6 3.75C4.94809 3.75 3.93834 3.93046 3 4.26212V18.5121C3.93834 18.1805 4.94809 18 6 18C8.30506 18 10.4077 18.8666 12 20.2917M12 6.04168C13.5923 4.61656 15.6949 3.75 18 3.75C19.0519 3.75 20.0617 3.93046 21 4.26212V18.5121C20.0617 18.1805 19.0519 18 18 18C15.6949 18 13.5923 18.8666 12 20.2917M12 6.04168V20.2917" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-keyboard" viewBox="0 0 24 24">
      <rect x="2.5" y="6.5" width="19" height="11" rx="2.25" ry="2.25" fill="none" stroke="currentColor" stroke-width="1.5"/>
      <path d="M6.5 9.5H7.5M9.5 9.5H10.5M12.5 9.5H13.5M15.5 9.5H16.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
      <path d="M6.5 12.5H7.5M9.5 12.5H10.5M12.5 12.5H13.5M15.5 12.5H16.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
      <path d="M8.5 15.5H15.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
    </symbol>
    <symbol id="icon-pencil-square" viewBox="0 0 24 24">
      <path d="M16.8617 4.48667L18.5492 2.79917C19.2814 2.06694 20.4686 2.06694 21.2008 2.79917C21.9331 3.53141 21.9331 4.71859 21.2008 5.45083L10.5822 16.0695C10.0535 16.5981 9.40144 16.9868 8.68489 17.2002L6 18L6.79978 15.3151C7.01323 14.5986 7.40185 13.9465 7.93052 13.4178L16.8617 4.48667ZM16.8617 4.48667L19.5 7.12499M18 14V18.75C18 19.9926 16.9926 21 15.75 21H5.25C4.00736 21 3 19.9926 3 18.75V8.24999C3 7.00735 4.00736 5.99999 5.25 5.99999H10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-link" viewBox="0 0 24 24">
      <path d="M13.1903 8.68842C13.6393 8.90291 14.0601 9.19611 14.432 9.56802C16.1893 11.3254 16.1893 14.1746 14.432 15.932L9.93198 20.432C8.17462 22.1893 5.32538 22.1893 3.56802 20.432C1.81066 18.6746 1.81066 15.8254 3.56802 14.068L5.32499 12.311M18.675 11.689L20.432 9.93198C22.1893 8.17462 22.1893 5.32538 20.432 3.56802C18.6746 1.81066 15.8254 1.81066 14.068 3.56802L9.56802 8.06802C7.81066 9.82538 7.81066 12.6746 9.56802 14.432C9.93992 14.8039 10.3607 15.0971 10.8097 15.3116" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-chart-bar-square" viewBox="0 0 24 24">
      <path d="M7.5 14.25V16.5M10.5 12V16.5M13.5 9.75V16.5M16.5 7.5V16.5M6 20.25H18C19.2426 20.25 20.25 19.2426 20.25 18V6C20.25 4.75736 19.2426 3.75 18 3.75H6C4.75736 3.75 3.75 4.75736 3.75 6V18C3.75 19.2426 4.75736 20.25 6 20.25Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-cog-6-tooth" viewBox="0 0 24 24">
      <path d="M9.59356 3.94014C9.68397 3.39768 10.1533 3.00009 10.7033 3.00009H13.2972C13.8472 3.00009 14.3165 3.39768 14.4069 3.94014L14.6204 5.22119C14.6828 5.59523 14.9327 5.9068 15.2645 6.09045C15.3387 6.13151 15.412 6.17393 15.4844 6.21766C15.8095 6.41393 16.2048 6.47495 16.5604 6.34175L17.7772 5.88587C18.2922 5.69293 18.8712 5.9006 19.1462 6.37687L20.4432 8.6233C20.7181 9.09957 20.6085 9.70482 20.1839 10.0544L19.1795 10.8812C18.887 11.122 18.742 11.4938 18.7491 11.8726C18.7498 11.915 18.7502 11.9575 18.7502 12.0001C18.7502 12.0427 18.7498 12.0852 18.7491 12.1275C18.742 12.5064 18.887 12.8782 19.1795 13.119L20.1839 13.9458C20.6085 14.2953 20.7181 14.9006 20.4432 15.3769L19.1462 17.6233C18.8712 18.0996 18.2922 18.3072 17.7772 18.1143L16.5604 17.6584C16.2048 17.5252 15.8095 17.5862 15.4844 17.7825C15.412 17.8263 15.3387 17.8687 15.2645 17.9097C14.9327 18.0934 14.6828 18.4049 14.6204 18.779L14.4069 20.06C14.3165 20.6025 13.8472 21.0001 13.2972 21.0001H10.7033C10.1533 21.0001 9.68397 20.6025 9.59356 20.06L9.38005 18.779C9.31771 18.4049 9.06774 18.0934 8.73597 17.9097C8.66179 17.8687 8.58847 17.8263 8.51604 17.7825C8.19101 17.5863 7.79568 17.5252 7.44011 17.6584L6.22325 18.1143C5.70826 18.3072 5.12926 18.0996 4.85429 17.6233L3.55731 15.3769C3.28234 14.9006 3.39199 14.2954 3.81657 13.9458L4.82092 13.119C5.11343 12.8782 5.25843 12.5064 5.25141 12.1276C5.25063 12.0852 5.25023 12.0427 5.25023 12.0001C5.25023 11.9575 5.25063 11.915 5.25141 11.8726C5.25843 11.4938 5.11343 11.122 4.82092 10.8812L3.81657 10.0544C3.39199 9.70484 3.28234 9.09958 3.55731 8.62332L4.85429 6.37688C5.12926 5.90061 5.70825 5.69295 6.22325 5.88588L7.4401 6.34176C7.79566 6.47496 8.19099 6.41394 8.51603 6.21767C8.58846 6.17393 8.66179 6.13151 8.73597 6.09045C9.06774 5.9068 9.31771 5.59523 9.38005 5.22119L9.59356 3.94014Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
      <path d="M15 12C15 13.6569 13.6569 15 12 15C10.3431 15 9 13.6569 9 12C9 10.3432 10.3431 9.00001 12 9.00001C13.6569 9.00001 15 10.3432 15 12Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-magnifying-glass-plus" viewBox="0 0 24 24">
      <path d="M21 21L15.8033 15.8033M15.8033 15.8033C17.1605 14.4461 18 12.5711 18 10.5C18 6.35786 14.6421 3 10.5 3C6.35786 3 3 6.35786 3 10.5C3 14.6421 6.35786 18 10.5 18C12.5711 18 14.4461 17.1605 15.8033 15.8033ZM10.5 7.5V13.5M13.5 10.5H7.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-magnifying-glass-minus" viewBox="0 0 24 24">
      <path d="M21 21L15.8033 15.8033M15.8033 15.8033C17.1605 14.4461 18 12.5711 18 10.5C18 6.35786 14.6421 3 10.5 3C6.35786 3 3 6.35786 3 10.5C3 14.6421 6.35786 18 10.5 18C12.5711 18 14.4461 17.1605 15.8033 15.8033ZM13.5 10.5H7.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-plus" viewBox="0 0 24 24">
      <path d="M12 4.5V19.5M19.5 12L4.5 12" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-arrows-pointing-out" viewBox="0 0 24 24">
      <path d="M3.75 3.75V8.25M3.75 3.75H8.25M3.75 3.75L9 9M3.75 20.25V15.75M3.75 20.25H8.25M3.75 20.25L9 15M20.25 3.75L15.75 3.75M20.25 3.75V8.25M20.25 3.75L15 9M20.25 20.25H15.75M20.25 20.25V15.75M20.25 20.25L15 15" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-map" viewBox="0 0 24 24">
      <path d="M9 6.75002V15M15 9.00002V17.25M15.5031 20.7485L20.3781 18.311C20.7592 18.1204 21 17.7309 21 17.3047V4.82031C21 3.98401 20.1199 3.44007 19.3719 3.81408L15.5031 5.74847C15.1864 5.90683 14.8136 5.90683 14.4969 5.74847L9.50312 3.25158C9.1864 3.09322 8.8136 3.09322 8.49688 3.25158L3.62188 5.68908C3.24075 5.87965 3 6.26919 3 6.69531V19.1797C3 20.016 3.8801 20.56 4.62811 20.186L8.49688 18.2516C8.8136 18.0932 9.1864 18.0932 9.50312 18.2516L14.4969 20.7485C14.8136 20.9068 15.1864 20.9068 15.5031 20.7485Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-route" viewBox="0 0 24 24">
      <path d="M5 6C8 6 9 10 12 10C15 10 16 14 19 18" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
      <circle cx="5" cy="6" r="2" stroke="currentColor" stroke-width="1.5" fill="none"/>
      <circle cx="19" cy="18" r="2" stroke="currentColor" stroke-width="1.5" fill="none"/>
    </symbol>
    <symbol id="icon-trash" viewBox="0 0 24 24">
      <path d="M9 3.75h6M4.5 6.75h15M10.5 10.5v6.75M13.5 10.5v6.75M6.75 6.75v11.25A1.5 1.5 0 0 0 8.25 19.5h7.5a1.5 1.5 0 0 0 1.5-1.5V6.75M9 3.75h6a1.5 1.5 0 0 1 1.5 1.5v1.5H7.5v-1.5A1.5 1.5 0 0 1 9 3.75Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-x-mark" viewBox="0 0 24 24">
      <path d="M6 18L18 6M6 6L18 18" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-map-pin" viewBox="0 0 24 24">
      <path d="M15 10.5C15 12.1569 13.6569 13.5 12 13.5C10.3431 13.5 9 12.1569 9 10.5C9 8.84315 10.3431 7.5 12 7.5C13.6569 7.5 15 8.84315 15 10.5Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
      <path d="M19.5 10.5C19.5 17.6421 12 21.75 12 21.75C12 21.75 4.5 17.6421 4.5 10.5C4.5 6.35786 7.85786 3 12 3C16.1421 3 19.5 6.35786 19.5 10.5Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-circle-stack" viewBox="0 0 24 24">
      <path d="M20.25 6.375C20.25 8.65317 16.5563 10.5 12 10.5C7.44365 10.5 3.75 8.65317 3.75 6.375M20.25 6.375C20.25 4.09683 16.5563 2.25 12 2.25C7.44365 2.25 3.75 4.09683 3.75 6.375M20.25 6.375V17.625C20.25 19.9032 16.5563 21.75 12 21.75C7.44365 21.75 3.75 19.9032 3.75 17.625V6.375M20.25 6.375V10.125M3.75 6.375V10.125M20.25 10.125V13.875C20.25 16.1532 16.5563 18 12 18C7.44365 18 3.75 16.1532 3.75 13.875V10.125M20.25 10.125C20.25 12.4032 16.5563 14.25 12 14.25C7.44365 14.25 3.75 12.4032 3.75 10.125" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-signal" viewBox="0 0 24 24">
      <path d="M9.34835 14.6517C7.88388 13.1872 7.88388 10.8128 9.34835 9.34835M14.6517 9.34835C16.1161 10.8128 16.1161 13.1872 14.6517 14.6517M7.22703 16.773C4.59099 14.1369 4.59099 9.86307 7.22703 7.22703M16.773 7.22703C19.409 9.86307 19.409 14.1369 16.773 16.773M5.10571 18.8943C1.2981 15.0867 1.2981 8.91333 5.10571 5.10571M18.8943 5.10571C22.7019 8.91333 22.7019 15.0867 18.8943 18.8943M12 12H12.0075V12.0075H12V12ZM12.375 12C12.375 12.2071 12.2071 12.375 12 12.375C11.7929 12.375 11.625 12.2071 11.625 12C11.625 11.7929 11.7929 11.625 12 11.625C12.2071 11.625 12.375 11.7929 12.375 12Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-building-office-2" viewBox="0 0 24 24">
      <path d="M2.25 21H21.75M3.75 3V21M14.25 3V21M20.25 7.5V21M6.75 6.75H7.5M6.75 9.75H7.5M6.75 12.75H7.5M10.5 6.75H11.25M10.5 9.75H11.25M10.5 12.75H11.25M6.75 21V17.625C6.75 17.0037 7.25368 16.5 7.875 16.5H10.125C10.7463 16.5 11.25 17.0037 11.25 17.625V21M3 3H15M14.25 7.5H21M17.25 11.25H17.2575V11.2575H17.25V11.25ZM17.25 14.25H17.2575V14.2575H17.25V14.25ZM17.25 17.25H17.2575V17.2575H17.25V17.25Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-chevron-left" viewBox="0 0 24 24">
      <path d="M15.75 19.5L8.25 12L15.75 4.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-chevron-right" viewBox="0 0 24 24">
      <path d="M8.25 4.5L15.75 12L8.25 19.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-chevron-double-left" viewBox="0 0 24 24">
      <path d="M18.75 4.5L11.25 12L18.75 19.5M12.75 4.5L5.25 12L12.75 19.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-chevron-double-right" viewBox="0 0 24 24">
      <path d="M5.25 4.5L12.75 12L5.25 19.5M11.25 4.5L18.75 12L11.25 19.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-arrows-pointing-in" viewBox="0 0 24 24">
      <path d="M9 9L9 4.5M9 9L4.5 9M9 9L3.75 3.75M9 15L9 19.5M9 15L4.5 15M9 15L3.75 20.25M15 9H19.5M15 9V4.5M15 9L20.25 3.75M15 15H19.5M15 15L15 19.5M15 15L20.25 20.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-chevron-up" viewBox="0 0 24 24">
      <path d="M4.5 15.75L12 8.25L19.5 15.75" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
    <symbol id="icon-chevron-down" viewBox="0 0 24 24">
      <path d="M19.5 8.25L12 15.75L4.5 8.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </symbol>
  </svg>
  <div id="app" class="layout">
    <aside class="sidebar" aria-label="Primary tools">
      <div class="sidebar__section">
        <button class="sidebar__btn" data-sidebar-tool="layers" data-tooltip="Layers" aria-label="Layers" aria-pressed="false">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <use href="#icon-squares-2x2"></use>
          </svg>
        </button>
        <button class="sidebar__btn sidebar__btn--active" data-sidebar-tool="info" data-tooltip="Info" aria-label="Info" aria-pressed="true">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <use href="#icon-information-circle"></use>
          </svg>
        </button>
        <button class="sidebar__btn" data-sidebar-tool="manual" data-tooltip="User Manual" aria-label="User Manual" aria-pressed="false">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <use href="#icon-book-open"></use>
          </svg>
        </button>
        <button class="sidebar__btn" data-sidebar-tool="shortcuts" data-tooltip="Shortcuts" aria-label="Shortcuts" aria-pressed="false">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <use href="#icon-keyboard"></use>
          </svg>
        </button>
        <button class="sidebar__btn" data-sidebar-tool="edit" data-tooltip="Add / Edit" aria-label="Add / Edit" aria-pressed="false">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <use href="#icon-pencil-square"></use>
          </svg>
        </button>
        <button class="sidebar__btn" data-sidebar-tool="connect" data-tooltip="Connect / Splice" aria-label="Connect / Splice" aria-pressed="false">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <use href="#icon-link"></use>
          </svg>
        </button>
        <button class="sidebar__btn" data-sidebar-tool="reports" data-tooltip="Reports" aria-label="Reports" aria-pressed="false">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <use href="#icon-chart-bar-square"></use>
          </svg>
        </button>
        <button class="sidebar__btn" data-sidebar-tool="settings" data-tooltip="Settings" aria-label="Settings" aria-pressed="false">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <use href="#icon-cog-6-tooth"></use>
          </svg>
        </button>
      </div>
      <div class="sidebar__divider"></div>
      <div class="sidebar__section sidebar__section--bottom">
        <button class="sidebar__btn" data-action="zoom-in" data-tooltip="Zoom in" aria-label="Zoom in">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <use href="#icon-magnifying-glass-plus"></use>
          </svg>
        </button>
        <button class="sidebar__btn" data-action="zoom-out" data-tooltip="Zoom out" aria-label="Zoom out">
          <svg class="sidebar__icon" viewBox="0 0 24 24" aria-hidden="true">
            <use href="#icon-magnifying-glass-minus"></use>
          </svg>
        </button>
      </div>
    </aside>
    <div id="map">
      <div id="tool-status" class="tool-indicator" role="status" aria-live="polite" aria-atomic="true"></div>
      <div class="map-overlay-stack" aria-label="Map tools">
        <div class="map-search-bar" aria-label="Search">
          <div class="panel-search-stack">
            <div class="panel-search" id="asset-search">
              <div class="panel-search__label">Assets</div>
              <div class="panel-search__field">
                <input id="asset-search-input" placeholder="Search assets..." autocomplete="off" />
                <button class="btn btn-inline" id="asset-search-btn" type="button">Search</button>
              </div>
              <div id="asset-search-results" class="panel-search__results"></div>
            </div>
            <div class="panel-search" id="location-search">
              <div class="panel-search__label">Locations</div>
              <div class="panel-search__field">
                <input id="location-search-input" placeholder="Search locations..." autocomplete="off" />
                <button class="btn btn-inline" id="location-search-btn" type="button">Search</button>
              </div>
              <div id="location-search-results" class="panel-search__results"></div>
            </div>
          </div>
        </div>
      </div>
      <div class="simple-tools" id="simple-tools" aria-label="Quick tools">
        <div class="simple-tools__stack">
          <div class="simple-tools__primary">
            <div class="simple-tools__group">
              <button class="simple-fab simple-fab--primary" id="simple-add-toggle" type="button" data-tooltip="Add asset" aria-label="Add asset" aria-expanded="false" aria-controls="simple-add-menu">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <use href="#icon-plus"></use>
                </svg>
              </button>
              <div class="simple-menu" id="simple-add-menu" role="menu" aria-hidden="true">
                <div class="simple-menu__title">Add asset</div>
                <button class="simple-menu__item simple-tool-btn panel-tool-btn" type="button" data-tool="site">
                  <svg viewBox="0 0 24 24" aria-hidden="true">
                    <use href="#icon-map-pin"></use>
                  </svg>
                  Add Site
                </button>
                <button class="simple-menu__item simple-tool-btn panel-tool-btn" type="button" data-tool="manhole">
                  <svg viewBox="0 0 24 24" aria-hidden="true">
                    <use href="#icon-circle-stack"></use>
                  </svg>
                  Add Manhole
                </button>
                <button class="simple-menu__item simple-tool-btn panel-tool-btn" type="button" data-tool="tower">
                  <svg viewBox="0 0 24 24" aria-hidden="true">
                    <use href="#icon-signal"></use>
                  </svg>
                  Add Tower
                </button>
                <button class="simple-menu__item simple-tool-btn panel-tool-btn" type="button" data-tool="building">
                  <svg viewBox="0 0 24 24" aria-hidden="true">
                    <use href="#icon-building-office-2"></use>
                  </svg>
                  Add Building
                </button>
                <button class="simple-menu__item" type="button" id="bulk-add-assets-menu">
                  <svg viewBox="0 0 24 24" aria-hidden="true">
                    <use href="#icon-squares-2x2"></use>
                  </svg>
                  Bulk Add
                </button>
              </div>
            </div>
            <div class="simple-tools__divider"></div>
            <button class="simple-fab simple-tool-btn panel-tool-btn" type="button" data-tool="move" data-tooltip="Move asset" aria-label="Move asset">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <use href="#icon-arrows-pointing-out"></use>
              </svg>
            </button>
            <button class="simple-fab simple-tool-btn panel-tool-btn" type="button" data-tool="cable" data-tooltip="Draw cable" aria-label="Draw cable">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <use href="#icon-route"></use>
              </svg>
            </button>
            <button class="simple-fab simple-fab--ghost" id="simple-cancel-btn" type="button" data-tooltip="Cancel tool" aria-label="Cancel tool">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <use href="#icon-x-mark"></use>
              </svg>
            </button>
          </div>
          <div class="simple-tools__secondary-row">
            <button class="simple-fab simple-fab--ghost simple-tools__toggle" id="simple-tools-toggle" type="button" data-tooltip="Collapse tools" aria-label="Collapse tools">
              <svg viewBox="0 0 24 24" aria-hidden="true" class="icon-expanded">
                <use href="#icon-chevron-down"></use>
              </svg>
              <svg viewBox="0 0 24 24" aria-hidden="true" class="icon-collapsed">
                <use href="#icon-chevron-up"></use>
              </svg>
            </button>
            <div class="simple-tools__secondary">
              <button class="simple-fab simple-fab--ghost simple-tool-btn panel-tool-btn" type="button" data-tool="bulk-delete" data-tooltip="Bulk delete" aria-label="Bulk delete">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <use href="#icon-trash"></use>
                </svg>
              </button>
              <button class="simple-fab simple-fab--ghost simple-panel-btn" type="button" data-panel="info" data-tooltip="Info panel" aria-label="Show info panel">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <use href="#icon-information-circle"></use>
                </svg>
              </button>
              <button class="simple-fab simple-fab--ghost simple-panel-btn" type="button" data-panel="shortcuts" data-tooltip="Shortcuts" aria-label="Open shortcuts">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <use href="#icon-keyboard"></use>
                </svg>
              </button>
              <button class="simple-fab simple-fab--ghost simple-panel-btn" type="button" data-panel="settings" data-tooltip="Settings" aria-label="Open settings">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <use href="#icon-cog-6-tooth"></use>
                </svg>
              </button>
            </div>
          </div>
        </div>
      </div>
      <div class="simple-bulk-panel" id="simple-bulk-panel" aria-hidden="true"></div>
      <div class="map-bottom-bar" aria-label="Map controls">
        <div class="map-legend-dock" aria-label="Pin legend">
          <details class="map-legend">
            <summary class="map-legend__summary">
              <span class="map-legend__title">Pins</span>
              <svg class="map-legend__chevron" viewBox="0 0 24 24" aria-hidden="true">
                <use href="#icon-chevron-up"></use>
              </svg>
            </summary>
            <div class="map-legend__body">
              <div class="map-legend__item">
                <span class="map-legend__icon" style="color: var(--pin-site);">
                  <svg viewBox="0 0 64 64" aria-hidden="true">
                    <path class="pin-base" d="M32 4C21.4 4 13 12.4 13 23C13 39.1 32 58 32 58C32 58 51 39.1 51 23C51 12.4 42.6 4 32 4Z"></path>
                    <path class="pin-glyph" d="M32 13L24 29H40Z"></path>
                    <rect class="pin-glyph" x="27" y="29" width="10" height="4" rx="1"></rect>
                  </svg>
                </span>
                <span class="map-legend__label">Site</span>
                <span class="map-legend__count" data-legend-count="site">0</span>
              </div>
              <div class="map-legend__item">
                <span class="map-legend__icon" style="color: var(--pin-tower);">
                  <svg viewBox="0 0 64 64" aria-hidden="true">
                    <path class="pin-base" d="M32 4C21.4 4 13 12.4 13 23C13 39.1 32 58 32 58C32 58 51 39.1 51 23C51 12.4 42.6 4 32 4Z"></path>
                    <path class="pin-glyph--stroke" d="M32 11V32.5M25 22.5H39"></path>
                    <path class="pin-glyph--stroke" d="M28 11a4 4 0 0 1 8 0"></path>
                  </svg>
                </span>
                <span class="map-legend__label">Tower</span>
                <span class="map-legend__count" data-legend-count="tower">0</span>
              </div>
              <div class="map-legend__item">
                <span class="map-legend__icon" style="color: var(--pin-manhole);">
                  <svg viewBox="0 0 64 64" aria-hidden="true">
                    <path class="pin-base" d="M32 4C21.4 4 13 12.4 13 23C13 39.1 32 58 32 58C32 58 51 39.1 51 23C51 12.4 42.6 4 32 4Z"></path>
                    <circle class="pin-glyph--stroke" cx="32" cy="22" r="7"></circle>
                    <path class="pin-glyph--stroke" d="M25 22H39M32 15V29"></path>
                  </svg>
                </span>
                <span class="map-legend__label">Manhole</span>
                <span class="map-legend__count" data-legend-count="manhole">0</span>
              </div>
              <div class="map-legend__item">
                <span class="map-legend__icon" style="color: var(--pin-building);">
                  <svg viewBox="0 0 64 64" aria-hidden="true">
                    <path class="pin-base" d="M32 4C21.4 4 13 12.4 13 23C13 39.1 32 58 32 58C32 58 51 39.1 51 23C51 12.4 42.6 4 32 4Z"></path>
                    <rect class="pin-glyph" x="23" y="13" width="18" height="20" rx="2"></rect>
                    <rect class="pin-window" x="26" y="16" width="3" height="3" rx="0.6"></rect>
                    <rect class="pin-window" x="35" y="16" width="3" height="3" rx="0.6"></rect>
                    <rect class="pin-window" x="26" y="21" width="3" height="3" rx="0.6"></rect>
                    <rect class="pin-window" x="35" y="21" width="3" height="3" rx="0.6"></rect>
                    <rect class="pin-window" x="30" y="26" width="4" height="7" rx="0.6"></rect>
                  </svg>
                </span>
                <span class="map-legend__label">Building</span>
                <span class="map-legend__count" data-legend-count="building">0</span>
              </div>
            </div>
          </details>
        </div>
        <div class="layout-toggle" id="layout-toggle" aria-label="Layout controls">
          <button class="layout-toggle__btn" type="button" data-layout-toggle="sidebar" aria-label="Toggle sidebar" aria-pressed="false">
            <svg viewBox="0 0 24 24" aria-hidden="true" class="icon-expanded">
              <use href="#icon-chevron-double-left"></use>
            </svg>
            <svg viewBox="0 0 24 24" aria-hidden="true" class="icon-collapsed">
              <use href="#icon-chevron-double-right"></use>
            </svg>
            <span>Sidebar</span>
          </button>
          <button class="layout-toggle__btn" type="button" data-layout-toggle="panel" aria-label="Toggle panel" aria-pressed="false">
            <svg viewBox="0 0 24 24" aria-hidden="true" class="icon-expanded">
              <use href="#icon-chevron-right"></use>
            </svg>
            <svg viewBox="0 0 24 24" aria-hidden="true" class="icon-collapsed">
              <use href="#icon-chevron-left"></use>
            </svg>
            <span>Panel</span>
          </button>
        </div>
      </div>
    </div>

    <aside class="panel">
      <div class="panel-inner">
        <header class="panel-header">
          <div>
            <div class="brand-title">Fiber Studio</div>
            <div class="brand-sub">Plan, connect, and trace the network</div>
          </div>
        </header>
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
                <li>Click ODF, OLT, ONU, or splitter ports to trace a path.</li>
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
                  Open the cabinet view from a site or tower, then connect ODF/OLT/ONU ports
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

          <section class="panel-view" data-panel="shortcuts">
            <div class="section-head">
              <h3>Shortcuts</h3>
            </div>
            <div class="card">
              <h4 class="section-title">Add tools</h4>
              <div class="manual-shortcuts">
                <span class="manual-chip">Add Site <code>S</code></span>
                <span class="manual-chip">Add Manhole <code>M</code></span>
                <span class="manual-chip">Add Tower <code>T</code></span>
                <span class="manual-chip">Add / Edit panel <code>B</code></span>
                <span class="manual-chip">Draw Cable <code>C</code></span>
                <span class="manual-chip">Bulk Delete <code>D</code></span>
              </div>
              <div class="small" style="margin-top: 10px;">Shortcuts are disabled while typing in a field.</div>
            </div>
            <div class="card">
              <h4 class="section-title">Navigation</h4>
              <div class="manual-shortcuts">
                <span class="manual-chip">Info panel <code>I</code></span>
                <span class="manual-chip">Cancel tool <code>Esc</code></span>
                <span class="manual-chip">Undo cable point <code>Backspace</code></span>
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
                <button class="btn btn-inline" id="basemap-toggle" type="button">Next: Satellite (Esri)</button>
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
                  <use href="#icon-map-pin"></use>
                </svg>
                Add Site
              </button>
              <button class="tool-btn panel-tool-btn" id="tool-manhole" data-tool="manhole">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <use href="#icon-circle-stack"></use>
                </svg>
                Add Manhole
              </button>
              <button class="tool-btn panel-tool-btn" id="tool-tower" data-tool="tower">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <use href="#icon-signal"></use>
                </svg>
                Add Tower
              </button>
              <button class="tool-btn panel-tool-btn" id="tool-building" data-tool="building">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <use href="#icon-building-office-2"></use>
                </svg>
                Add Building
              </button>
              <button class="tool-btn panel-tool-btn" id="tool-move" data-tool="move">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <use href="#icon-arrows-pointing-out"></use>
                </svg>
                Move Asset
              </button>
              <button class="tool-btn panel-tool-btn btn-danger" id="tool-bulk-delete" data-tool="bulk-delete">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                  <use href="#icon-trash"></use>
                </svg>
                Bulk Delete
              </button>
            </div>
            <div class="panel-actions">
              <button class="btn btn-ghost" id="bulk-add-assets-btn" type="button">Bulk add assets</button>
            </div>
            <div class="small">Pick a tool, then click the map. Click the active tool again or press Esc to exit.</div>
          </section>

          <section class="panel-view" data-panel="connect">
            <div class="section-head">
              <h3>Connect / Splice</h3>
            </div>
            <button class="tool-btn panel-tool-btn" id="tool-cable" data-tool="cable">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <use href="#icon-route"></use>
              </svg>
              Draw Cable
            </button>
            <div class="small">Draw cable: click start, click route points, then click end.</div>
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
              <div class="simple-toggle" style="margin-top: 14px;">
                <div class="simple-toggle__meta">
                  <div class="simple-toggle__label">Dark mode</div>
                  <div class="small">Switch between light and dark themes.</div>
                </div>
                <label class="simple-switch">
                  <input type="checkbox" id="theme-toggle" />
                  <span class="simple-switch__track">
                    <span class="simple-switch__thumb"></span>
                  </span>
                </label>
              </div>
                <div class="simple-range" style="margin-top: 14px;">
                  <div class="simple-toggle__meta">
                    <div class="simple-toggle__label">Pin size</div>
                    <div class="small">Adjust the size of pins on the map.</div>
                  </div>
                  <div class="simple-range__control">
                    <input type="range" id="pin-size-range" />
                    <div class="simple-range__value" id="pin-size-value">100%</div>
                  </div>
                </div>
                <div class="simple-range" style="margin-top: 14px;">
                  <div class="simple-toggle__meta">
                    <div class="simple-toggle__label">Cable arrow size</div>
                    <div class="small">Adjust the size of cable direction arrows.</div>
                  </div>
                  <div class="simple-range__control">
                    <input type="range" id="arrow-size-range" />
                    <div class="simple-range__value" id="arrow-size-value">12px</div>
                  </div>
                </div>
                <div class="cluster-settings" style="margin-top: 16px;">
                  <div class="simple-toggle__meta">
                    <div class="simple-toggle__label">Clustering strength</div>
                    <div class="small">Pick how strongly pins merge when you zoom out.</div>
                  </div>
                <div class="simple-range__control">
                  <input type="range" id="cluster-radius-range" />
                  <div class="simple-range__value" id="cluster-radius-value">60px</div>
                </div>
                <div class="form-field" style="margin-top: 10px;">
                  <label class="form-label" for="cluster-disable-zoom">Disable clustering at zoom ≥</label>
                  <input id="cluster-disable-zoom" type="number" min="0" max="24" step="0.5" />
                </div>
                <div class="form-error" id="cluster-thresholds-error"></div>
                <div class="form-hint" id="cluster-thresholds-hint"></div>
                <div class="panel-actions" style="margin-top: 8px;">
                  <button class="btn btn-ghost" id="cluster-thresholds-reset" type="button">Reset defaults</button>
                </div>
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
    <div id="trace-studio" class="trace-studio" aria-hidden="true">
      <div class="trace-studio__panel">
        <div class="trace-studio__header">
        <div class="trace-studio__eyebrow">Fiber journey</div>
          <div class="trace-studio__title" id="trace-studio-title">Trace</div>
          <div class="trace-studio__subtitle" id="trace-studio-subtitle">Select a fiber or port to trace.</div>
          <div class="trace-studio__actions">
            <button class="btn btn-ghost btn-sm" type="button" id="trace-studio-fit">Fit to map</button>
            <button class="btn btn-ghost btn-sm" type="button" id="trace-studio-clear">Clear</button>
            <button class="btn btn-ghost btn-sm" type="button" id="trace-studio-close">Close</button>
          </div>
        </div>
        <div class="trace-studio__summary" id="trace-studio-summary"></div>
        <div class="trace-studio__body" id="trace-studio-body"></div>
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
