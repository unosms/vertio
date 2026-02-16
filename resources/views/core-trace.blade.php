<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Core Tracing</title>
    <link rel="icon" type="image/png" href="{{ asset('logo.png') }}">
    <meta name="app-base-url" content="{{ rtrim(url('/'), '/') }}">
    @vite(['resources/css/app.css', 'resources/js/core-trace/main.jsx'])
</head>
<body>
    <div class="trace-shell">
        <header class="trace-header">
            <div>
                <div class="trace-title">Core Tracing</div>
                <div class="trace-subtitle">Track each cable, tube, and fiber hop in a clear Mermaid path.</div>
            </div>
        </header>

        <section class="trace-panel">
            <div class="trace-controls">
                <div class="trace-control">
                    <label for="trace-start-type">Start type</label>
                    <select id="trace-start-type"></select>
                </div>
                <div class="trace-control">
                    <label for="trace-start-node">Start node</label>
                    <select id="trace-start-node"></select>
                </div>
                <div class="trace-control">
                    <label for="trace-direction">Direction</label>
                    <select id="trace-direction">
                        <option value="downstream">Downstream</option>
                        <option value="upstream">Upstream</option>
                    </select>
                </div>
                <div class="trace-control">
                    <label for="trace-mode">Mode</label>
                    <select id="trace-mode">
                        <option value="single">Single path</option>
                        <option value="allBranches">All branches</option>
                    </select>
                </div>
                <button class="trace-button" id="trace-run" type="button">Trace</button>
            </div>
            <div class="trace-settings">
                <div class="trace-setting-hint">Single path gives the clearest hop-by-hop view.</div>
            </div>
        </section>

        <main class="trace-main">
            <div class="trace-canvas">
                <div class="trace-empty" id="trace-empty">Run a trace to see the path.</div>
                <div class="mermaid" id="trace-diagram"></div>
            </div>
            <aside class="trace-steps">
                <div class="trace-steps__header">
                    <div>Trace Steps</div>
                    <div id="trace-count">0 hops</div>
                </div>
                <div class="trace-warnings" id="trace-warnings"></div>
                <div class="trace-step-list" id="trace-steps"></div>
            </aside>
        </main>
    </div>
</body>
</html>
