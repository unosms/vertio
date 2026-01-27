import { useEffect, useMemo, useState } from 'react';
import ReactFlow, { Background, Controls, MiniMap, type Edge } from 'reactflow';
import 'reactflow/dist/style.css';
import type { TraceOptions, TraceResult, TraceStep } from './types';
import { fetchTrace, fetchTraceOptions } from './api';
import { buildFlowGraphWithLayout } from './traceGraph';

const START_TYPE_OPTIONS = [
    { value: 'SITE', label: 'Site' },
    { value: 'BUILDING', label: 'Building' },
    { value: 'CLOSURE', label: 'Box/Closure' },
    { value: 'SPLITTER', label: 'Splitter' },
    { value: 'FIBER', label: 'Fiber/Core' },
    { value: 'ODF_PORT', label: 'ODF Port' },
    { value: 'OLT_PORT', label: 'OLT Port' },
    { value: 'BOX_PORT', label: 'Box Port' },
    { value: 'TERMINAL_PORT', label: 'Terminal Port' },
];

function optionsForType(options: TraceOptions | null, type: string) {
    if (!options) return [];
    switch (type) {
        case 'SITE':
            return options.sites;
        case 'BUILDING':
            return options.buildings;
        case 'CLOSURE':
            return options.closures;
        case 'SPLITTER':
            return options.splitters;
        case 'FIBER':
            return options.fibers;
        case 'ODF_PORT':
            return options.odf_ports;
        case 'OLT_PORT':
            return options.olt_ports;
        case 'BOX_PORT':
            return options.box_ports;
        case 'TERMINAL_PORT':
            return options.terminal_ports;
        default:
            return [];
    }
}

function TraceNode({ data }: { data: { id: string; type: string; label: string; meta?: Record<string, unknown> } }) {
    const type = data.type || 'NODE';
    const iconMap: Record<string, string> = {
        SITE: '🏢',
        BUILDING: '🏠',
        MANHOLE: '🕳️',
        TOWER: '📡',
        CLOSURE: '🧰',
        CABLE: '🧵',
        CABLE_SEGMENT: '➖',
        FIBER: '🧵',
        ODF: '🗄️',
        ODF_PORT: '🔌',
        OLT: '🖧',
        OLT_PORT: '🔗',
        SPLITTER: '🔀',
        SPLITTER_PORT: '🔹',
        BOX_PORT: '📦',
        TERMINAL_PORT: '🏷️',
        SPLICE: '🪢',
        PATCH: '🎛️',
        BUNDLE: '🧩',
    };

    return (
        <div className={`trace-node trace-node--${type.toLowerCase()}`}>
            <div className="trace-node__type">
                <span>{iconMap[type] || '•'}</span>
                <span>{type.replace('_', ' ')}</span>
            </div>
            <div className="trace-node__label">{data.label}</div>
        </div>
    );
}

function StepCard({ step, active, onSelect }: { step: TraceStep; active: boolean; onSelect: () => void }) {
    const fromLabel = step.from?.label || step.from?.id || 'Unknown';
    const toLabel = step.to?.label || step.to?.id || 'Unknown';
    return (
        <button className={`trace-step ${active ? 'is-active' : ''}`} onClick={onSelect} type="button">
            <div className="trace-step__title">{step.label}</div>
            <div className="trace-step__subtitle">{fromLabel} → {toLabel}</div>
            <div className="trace-step__meta">
                {Object.entries(step.meta || {}).slice(0, 5).map(([key, value]) => (
                    <span key={key} className="trace-step__chip">
                        {key}: {String(value)}
                    </span>
                ))}
            </div>
        </button>
    );
}

export default function App() {
    const [options, setOptions] = useState<TraceOptions | null>(null);
    const [startType, setStartType] = useState('SITE');
    const [startId, setStartId] = useState<number | null>(null);
    const [direction, setDirection] = useState<'downstream' | 'upstream'>('downstream');
    const [mode, setMode] = useState<'single' | 'allBranches'>('single');
    const [trace, setTrace] = useState<TraceResult | null>(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [activeEdge, setActiveEdge] = useState<string | null>(null);
    const [zoom, setZoom] = useState(1);
    const [bundleThreshold, setBundleThreshold] = useState(0.7);
    const [layoutMode, setLayoutMode] = useState<'linear' | 'network'>('linear');

    useEffect(() => {
        fetchTraceOptions()
            .then((data) => {
                setOptions(data);
                const defaultList = optionsForType(data, startType);
                if (defaultList.length && !startId) {
                    setStartId(defaultList[0].id);
                }
            })
            .catch((err) => setError(err.message));
    }, []);

    useEffect(() => {
        if (!options) return;
        const list = optionsForType(options, startType);
        if (list.length) {
            setStartId(list[0].id);
        } else {
            setStartId(null);
        }
    }, [options, startType]);

    const runTrace = async () => {
        if (!startId) {
            setError('Select a start node first.');
            return;
        }
        setError(null);
        setLoading(true);
        try {
            const result = await fetchTrace({
                startType,
                startId,
                direction,
                mode,
            });
            setTrace(result);
            setLayoutMode(mode === 'single' ? 'linear' : 'network');
            setActiveEdge(null);
        } catch (err) {
            setError(err instanceof Error ? err.message : 'Trace failed');
        } finally {
            setLoading(false);
        }
    };

    const bundled = zoom < bundleThreshold;
    const flowGraph = useMemo(() => {
        if (!trace) return { nodes: [], edges: [] };
        return buildFlowGraphWithLayout(trace, bundled, layoutMode);
    }, [trace, bundled, layoutMode]);

    const styledEdges: Edge[] = useMemo(() => {
        return flowGraph.edges.map((edge) => {
            if (edge.id === activeEdge) {
                return {
                    ...edge,
                    style: { ...(edge.style || {}), stroke: '#f97316', strokeWidth: 3 },
                    animated: true,
                };
            }
            return edge;
        });
    }, [flowGraph.edges, activeEdge]);

    const warnings = trace?.warnings || [];
    const steps = trace?.steps || [];

    return (
        <div className="trace-shell">
            <header className="trace-header">
                <div>
                    <div className="trace-title">Core Tracing</div>
                    <div className="trace-subtitle">End-to-end fiber path visualization with splices, patches, and splits.</div>
                </div>
                <div className="trace-actions">
                    <div className="trace-pill">{direction === 'downstream' ? 'Downstream' : 'Upstream'}</div>
                    <div className="trace-pill">{mode === 'single' ? 'Single path' : 'All branches'}</div>
                </div>
            </header>

            <section className="trace-panel">
                <div className="trace-controls">
                    <div className="trace-control">
                        <label>Start type</label>
                        <select value={startType} onChange={(e) => setStartType(e.target.value)}>
                            {START_TYPE_OPTIONS.map((opt) => (
                                <option key={opt.value} value={opt.value}>
                                    {opt.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="trace-control">
                        <label>Start node</label>
                        <select value={startId ?? ''} onChange={(e) => setStartId(Number(e.target.value))}>
                            <option value="">Select...</option>
                            {optionsForType(options, startType).map((opt) => (
                                <option key={opt.id} value={opt.id}>
                                    {opt.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="trace-control">
                        <label>Direction</label>
                        <select value={direction} onChange={(e) => setDirection(e.target.value as 'downstream' | 'upstream')}>
                            <option value="downstream">Downstream</option>
                            <option value="upstream">Upstream</option>
                        </select>
                    </div>

                    <div className="trace-control">
                        <label>Mode</label>
                        <select value={mode} onChange={(e) => setMode(e.target.value as 'single' | 'allBranches')}>
                            <option value="single">Single path</option>
                            <option value="allBranches">All branches</option>
                        </select>
                    </div>

                    <button className="trace-button" onClick={runTrace} disabled={loading}>
                        {loading ? 'Tracing…' : 'Trace'}
                    </button>
                </div>

                <div className="trace-settings">
                    <div className="trace-control">
                        <label>Bundle zoom threshold</label>
                        <input
                            type="range"
                            min="0.2"
                            max="1.2"
                            step="0.05"
                            value={bundleThreshold}
                            onChange={(e) => setBundleThreshold(Number(e.target.value))}
                        />
                        <div className="trace-setting-hint">Zoom below {bundleThreshold.toFixed(2)} to bundle hops.</div>
                    </div>
                    <div className="trace-legend">
                        <span className="trace-legend__item"><i className="legend-dot legend-dot--split" /> Split</span>
                        <span className="trace-legend__item"><i className="legend-dot legend-dot--splice" /> Splice</span>
                        <span className="trace-legend__item"><i className="legend-dot legend-dot--patch" /> Patch</span>
                    </div>
                    <div className="trace-control">
                        <label>Layout</label>
                        <select value={layoutMode} onChange={(e) => setLayoutMode(e.target.value as 'linear' | 'network')}>
                            <option value="linear">Linear path</option>
                            <option value="network">Network map</option>
                        </select>
                        <div className="trace-setting-hint">Linear view follows the hop order for clarity.</div>
                    </div>
                </div>
            </section>

            <main className="trace-main">
                <div className="trace-graph">
                    {error && <div className="trace-error">{error}</div>}
                    {!trace && !error && <div className="trace-empty">Run a trace to see the network path.</div>}
                    {trace && (
                        <ReactFlow
                            nodes={flowGraph.nodes}
                            edges={styledEdges}
                            nodeTypes={{ trace: TraceNode }}
                            fitView
                            onMove={(evt, viewport) => setZoom(viewport.zoom)}
                        >
                            <Background color="#94a3b8" gap={18} />
                            <MiniMap pannable zoomable />
                            <Controls />
                        </ReactFlow>
                    )}
                </div>
                <aside className="trace-steps">
                    <div className="trace-steps__header">
                        <div>Trace Steps</div>
                        <div className="trace-steps__count">{steps.length} hops</div>
                    </div>
                    {warnings.length > 0 && (
                        <div className="trace-warnings">
                            {warnings.map((warning, index) => (
                                <div key={`${warning.code}-${index}`} className="trace-warning">
                                    <strong>{warning.code.toUpperCase()}:</strong> {warning.message}
                                </div>
                            ))}
                        </div>
                    )}
                    <div className="trace-step-list">
                        {steps.map((step) => (
                            <StepCard
                                key={step.id}
                                step={step}
                                active={activeEdge === step.id}
                                onSelect={() => setActiveEdge(step.id)}
                            />
                        ))}
                    </div>
                </aside>
            </main>
        </div>
    );
}
