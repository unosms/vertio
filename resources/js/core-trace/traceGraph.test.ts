import { describe, expect, it } from 'vitest';
import { buildFlowGraph } from './traceGraph';
import type { TraceResult } from './types';

const sample: TraceResult = {
    nodes: [
        { id: 'OLT_PORT:1', type: 'OLT_PORT', label: 'OLT Port 1', meta: {} },
        { id: 'PATCH:1', type: 'PATCH', label: 'Patch', meta: {} },
        { id: 'ODF_PORT:1', type: 'ODF_PORT', label: 'ODF Port 1', meta: {} },
    ],
    edges: [
        {
            id: 'edge-1',
            source: 'OLT_PORT:1',
            target: 'PATCH:1',
            label: 'Patch',
            kind: 'patch',
            meta: {},
        },
        {
            id: 'edge-2',
            source: 'PATCH:1',
            target: 'ODF_PORT:1',
            label: 'Patch',
            kind: 'patch',
            meta: {},
        },
    ],
    steps: [],
    warnings: [],
};

describe('buildFlowGraph', () => {
    it('maps trace result into React Flow nodes/edges', () => {
        const graph = buildFlowGraph(sample, false);
        expect(graph.nodes.length).toBe(3);
        expect(graph.edges.length).toBe(2);
        expect(graph.nodes[0].data?.label).toContain('OLT');
    });

    it('bundles nodes when enabled', () => {
        const graph = buildFlowGraph(sample, true);
        expect(graph.nodes.length).toBeGreaterThan(0);
        expect(graph.edges.length).toBeGreaterThan(0);
    });
});
