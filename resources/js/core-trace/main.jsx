import mermaid from 'mermaid';
import './styles.css';
import { resolveAppUrl } from '../shared/url.js';

const START_TYPE_OPTIONS = [
    { value: 'SITE', label: 'Site' },
    { value: 'BUILDING', label: 'Building' },
    { value: 'CLOSURE', label: 'Box/Closure' },
    { value: 'SPLITTER', label: 'Splitter' },
    { value: 'FIBER', label: 'Fiber/Core' },
    { value: 'ODF_PORT', label: 'ODF Port' },
    { value: 'OLT_PORT', label: 'OLT Port' },
    { value: 'ONU_PORT', label: 'ONU Port' },
    { value: 'ONU', label: 'ONU' },
    { value: 'BOX_PORT', label: 'Box Port' },
    { value: 'TERMINAL_PORT', label: 'Terminal Port' },
];

const state = {
    options: null,
    trace: null,
    activeEdge: null,
};

const elements = {
    startType: document.getElementById('trace-start-type'),
    startNode: document.getElementById('trace-start-node'),
    direction: document.getElementById('trace-direction'),
    mode: document.getElementById('trace-mode'),
    button: document.getElementById('trace-run'),
    diagram: document.getElementById('trace-diagram'),
    empty: document.getElementById('trace-empty'),
    steps: document.getElementById('trace-steps'),
    warnings: document.getElementById('trace-warnings'),
    count: document.getElementById('trace-count'),
};

function renderStartTypeOptions() {
    if (!elements.startType) return;
    elements.startType.innerHTML = START_TYPE_OPTIONS.map(
        (opt) => `<option value="${opt.value}">${opt.label}</option>`,
    ).join('');
}

function optionListForType(type) {
    if (!state.options) return [];
    switch (type) {
        case 'SITE':
            return state.options.sites;
        case 'BUILDING':
            return state.options.buildings;
        case 'CLOSURE':
            return state.options.closures;
        case 'SPLITTER':
            return state.options.splitters;
        case 'FIBER':
            return state.options.fibers;
        case 'ODF_PORT':
            return state.options.odf_ports;
        case 'OLT_PORT':
            return state.options.olt_ports;
        case 'ONU_PORT':
            return state.options.onu_ports;
        case 'ONU':
            return state.options.onus;
        case 'BOX_PORT':
            return state.options.box_ports;
        case 'TERMINAL_PORT':
            return state.options.terminal_ports;
        default:
            return [];
    }
}

function renderStartNodes(type) {
    if (!elements.startNode) return;
    const options = optionListForType(type);
    elements.startNode.innerHTML = '<option value="">Select...</option>' +
        options.map((opt) => `<option value="${opt.id}">${opt.label}</option>`).join('');
    if (options.length) {
        elements.startNode.value = String(options[0].id);
    }
}

async function fetchOptions() {
    const res = await fetch(resolveAppUrl('/api/trace/options'), { headers: { Accept: 'application/json' } });
    if (!res.ok) throw new Error('Failed to load trace options');
    state.options = await res.json();
}

async function fetchTrace(params) {
    const query = new URLSearchParams(params);
    const traceUrl = resolveAppUrl(`/api/trace?${query.toString()}`);
    const res = await fetch(traceUrl, { headers: { Accept: 'application/json' } });
    if (!res.ok) {
        const text = await res.text();
        throw new Error(text || 'Trace failed');
    }
    return res.json();
}

function renderWarnings(warnings) {
    if (!elements.warnings) return;
    if (!warnings || !warnings.length) {
        elements.warnings.innerHTML = '';
        return;
    }
    elements.warnings.innerHTML = warnings.map((w) => {
        return `<div class="trace-warning"><strong>${w.code.toUpperCase()}:</strong> ${w.message}</div>`;
    }).join('');
}

function renderSteps(steps) {
    if (!elements.steps) return;
    elements.steps.innerHTML = steps.map((step) => {
        const fromLabel = step.from?.label || step.from?.id || 'Unknown';
        const toLabel = step.to?.label || step.to?.id || 'Unknown';
        const chips = Object.entries(step.meta || {}).slice(0, 6).map(([key, value]) => {
            return `<span class="trace-step__chip">${key}: ${String(value)}</span>`;
        }).join('');
        const activeClass = step.id === state.activeEdge ? 'is-active' : '';
        return `
            <button class="trace-step ${activeClass}" data-edge-id="${step.id}" type="button">
                <div class="trace-step__title">${step.label}</div>
                <div class="trace-step__subtitle">${fromLabel} → ${toLabel}</div>
                <div class="trace-step__meta">${chips}</div>
            </button>
        `;
    }).join('');

    elements.steps.querySelectorAll('.trace-step').forEach((btn) => {
        btn.addEventListener('click', () => {
            state.activeEdge = btn.getAttribute('data-edge-id');
            renderSteps(steps);
            highlightActiveEdge();
        });
    });
}

function buildLinearGraph(steps) {
    const nodes = [];
    const nodeMap = new Map();
    const edges = [];

    steps.forEach((step) => {
        if (!step.from || !step.to) return;
        if (!nodeMap.has(step.from.id)) {
            nodeMap.set(step.from.id, step.from);
            nodes.push(step.from);
        }
        if (!nodeMap.has(step.to.id)) {
            nodeMap.set(step.to.id, step.to);
            nodes.push(step.to);
        }
        edges.push({
            id: step.id,
            source: step.from.id,
            target: step.to.id,
            label: step.meta?.label || step.label,
            kind: step.kind,
        });
    });

    return { nodes, edges };
}

function escapeMermaid(text) {
    return String(text)
        .replace(/"/g, "'")
        .replace(/\|/g, '/')
        .replace(/\n/g, ' ');
}

function wrapLabel(label, maxLen = 26) {
    const words = String(label).split(' ');
    const lines = [];
    let current = '';
    words.forEach((word) => {
        if ((current + ' ' + word).trim().length > maxLen) {
            lines.push(current.trim());
            current = word;
        } else {
            current += ' ' + word;
        }
    });
    if (current.trim()) lines.push(current.trim());
    return lines.slice(0, 3).join('<br/>');
}

function buildMermaidDefinition(steps) {
    const { nodes, edges } = buildLinearGraph(steps);
    const idMap = new Map();

    nodes.forEach((node, index) => {
        idMap.set(node.id, `n${index + 1}`);
    });

    const lines = ['flowchart LR'];
    lines.push('classDef start fill:#0ea5e9,color:#fff,stroke:#0ea5e9;');
    lines.push('classDef end fill:#0f766e,color:#fff,stroke:#0f766e;');
    lines.push('classDef node fill:#0f172a,color:#fff,stroke:#1e293b;');

    nodes.forEach((node, index) => {
        const nodeId = idMap.get(node.id);
        const label = wrapLabel(escapeMermaid(node.label));
        lines.push(`${nodeId}["${label}"]`);
        lines.push(`class ${nodeId} node;`);
        if (index === 0) {
            lines.push(`class ${nodeId} start;`);
        }
        if (index === nodes.length - 1) {
            lines.push(`class ${nodeId} end;`);
        }
    });

    edges.forEach((edge) => {
        const source = idMap.get(edge.source);
        const target = idMap.get(edge.target);
        const label = wrapLabel(escapeMermaid(edge.label || edge.kind), 20);
        lines.push(`${source} -- "${label}" --> ${target}`);
    });

    return lines.join('\n');
}

async function renderMermaid(trace) {
    if (!elements.diagram) return;
    if (!trace || !trace.steps || !trace.steps.length) {
        if (elements.empty) elements.empty.style.display = 'block';
        elements.diagram.innerHTML = '';
        return;
    }
    if (elements.empty) elements.empty.style.display = 'none';

    const definition = buildMermaidDefinition(trace.steps);
    const { svg } = await mermaid.render('trace-diagram', definition);
    elements.diagram.innerHTML = svg;
    highlightActiveEdge();
}

function highlightActiveEdge() {
    if (!elements.diagram) return;
    elements.diagram.querySelectorAll('path').forEach((path) => {
        path.classList.remove('is-active');
    });
    if (!state.activeEdge) return;
}

async function runTrace() {
    if (!elements.startNode?.value) {
        alert('Select a start node.');
        return;
    }
    const params = {
        startType: elements.startType.value,
        startId: elements.startNode.value,
        direction: elements.direction.value,
        mode: elements.mode.value,
    };

    state.activeEdge = null;
    const result = await fetchTrace(params);
    state.trace = result;
    renderWarnings(result.warnings || []);
    renderSteps(result.steps || []);
    await renderMermaid(result);
    if (elements.count) {
        elements.count.textContent = `${(result.steps || []).length} hops`;
    }
}

async function init() {
    mermaid.initialize({ startOnLoad: false, theme: 'base', themeVariables: { fontFamily: 'IBM Plex Sans' } });
    renderStartTypeOptions();
    await fetchOptions();
    renderStartNodes(elements.startType.value);

    elements.startType.addEventListener('change', () => {
        renderStartNodes(elements.startType.value);
    });

    elements.button.addEventListener('click', () => {
        runTrace().catch((err) => {
            alert(err.message || 'Trace failed');
        });
    });
}

if (elements.startType && elements.button) {
    init().catch((err) => {
        alert(err.message || 'Failed to initialize trace UI');
    });
}

