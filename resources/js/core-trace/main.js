import * as d3 from 'd3';
import './styles.css';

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
    svg: document.getElementById('trace-svg'),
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
    const res = await fetch('/api/trace/options', { headers: { Accept: 'application/json' } });
    if (!res.ok) throw new Error('Failed to load trace options');
    state.options = await res.json();
}

async function fetchTrace(params) {
    const query = new URLSearchParams(params);
    const res = await fetch(`/api/trace?${query.toString()}`, { headers: { Accept: 'application/json' } });
    if (!res.ok) {
        const text = await res.text();
        throw new Error(text || 'Trace failed');
    }
    return res.json();
}

function clearSvg() {
    if (!elements.svg) return;
    d3.select(elements.svg).selectAll('*').remove();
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
            label: step.label,
            kind: step.kind,
        });
    });

    return { nodes, edges };
}

function wrapLabel(label, maxLen = 24) {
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
    return lines.slice(0, 3);
}

function highlightActiveEdge() {
    if (!elements.svg) return;
    d3.select(elements.svg)
        .selectAll('.trace-edge')
        .classed('is-active', (d) => d.id === state.activeEdge);
}

function renderGraph(trace) {
    clearSvg();

    if (!trace || !trace.steps || !trace.steps.length) {
        if (elements.empty) elements.empty.style.display = 'block';
        return;
    }
    if (elements.empty) elements.empty.style.display = 'none';

    const { nodes, edges } = buildLinearGraph(trace.steps);
    const svg = d3.select(elements.svg);
    const container = elements.svg.parentElement;

    const nodeWidth = 220;
    const nodeHeight = 64;
    const gap = 70;
    const paddingX = 60;
    const height = 220;
    const width = Math.max(container?.clientWidth || 600, nodes.length * (nodeWidth + gap) + paddingX * 2);

    svg.attr('width', width).attr('height', height);

    const defs = svg.append('defs');
    defs.append('marker')
        .attr('id', 'arrow')
        .attr('viewBox', '0 -5 10 10')
        .attr('refX', 10)
        .attr('refY', 0)
        .attr('markerWidth', 6)
        .attr('markerHeight', 6)
        .attr('orient', 'auto')
        .append('path')
        .attr('d', 'M0,-5L10,0L0,5')
        .attr('fill', '#334155');

    const g = svg.append('g').attr('transform', `translate(${paddingX}, 80)`);

    const positions = new Map();
    nodes.forEach((node, index) => {
        positions.set(node.id, {
            x: index * (nodeWidth + gap),
            y: 0,
        });
    });

    g.selectAll('line')
        .data(edges)
        .enter()
        .append('line')
        .attr('class', 'trace-edge')
        .attr('x1', (d) => positions.get(d.source).x + nodeWidth)
        .attr('y1', (d) => positions.get(d.source).y + nodeHeight / 2)
        .attr('x2', (d) => positions.get(d.target).x)
        .attr('y2', (d) => positions.get(d.target).y + nodeHeight / 2)
        .attr('marker-end', 'url(#arrow)');

    g.selectAll('.edge-label')
        .data(edges)
        .enter()
        .append('text')
        .attr('class', 'edge-label')
        .attr('x', (d) => (positions.get(d.source).x + positions.get(d.target).x + nodeWidth) / 2)
        .attr('y', (d) => positions.get(d.source).y + nodeHeight / 2 - 12)
        .attr('text-anchor', 'middle')
        .text((d) => d.label);

    const nodeGroup = g.selectAll('.trace-node')
        .data(nodes)
        .enter()
        .append('g')
        .attr('class', (d, i) => `trace-node ${i === 0 ? 'is-start' : i === nodes.length - 1 ? 'is-end' : ''}`)
        .attr('transform', (d) => {
            const pos = positions.get(d.id);
            return `translate(${pos.x}, ${pos.y})`;
        });

    nodeGroup.append('rect')
        .attr('width', nodeWidth)
        .attr('height', nodeHeight)
        .attr('rx', 14)
        .attr('ry', 14);

    nodeGroup.append('text')
        .attr('x', 12)
        .attr('y', 24)
        .attr('class', 'node-type')
        .text((d) => d.type.replace('_', ' '));

    nodeGroup.each(function (d) {
        const lines = wrapLabel(d.label, 26);
        const text = d3.select(this).append('text').attr('class', 'node-label').attr('x', 12).attr('y', 44);
        lines.forEach((line, idx) => {
            text.append('tspan')
                .attr('x', 12)
                .attr('dy', idx === 0 ? 0 : 16)
                .text(line);
        });
    });

    highlightActiveEdge();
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
    renderGraph(result);
    if (elements.count) {
        elements.count.textContent = `${(result.steps || []).length} hops`;
    }
}

async function init() {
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
