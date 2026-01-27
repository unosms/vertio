import { describe, expect, it } from 'vitest';
import { buildFlowGraphWithLayout } from './traceGraph';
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
    steps: [
        {
            id: 'edge-1',
            kind: 'patch',
            label: 'Patch',
            from: { id: 'OLT_PORT:1', type: 'OLT_PORT', label: 'OLT Port 1', meta: {} },
            to: { id: 'PATCH:1', type: 'PATCH', label: 'Patch', meta: {} },
            meta: {},
        },
        {
            id: 'edge-2',
            kind: 'patch',
            label: 'Patch',
            from: { id: 'PATCH:1', type: 'PATCH', label: 'Patch', meta: {} },
            to: { id: 'ODF_PORT:1', type: 'ODF_PORT', label: 'ODF Port 1', meta: {} },
            meta: {},
        },
    ],
    warnings: [],
};

describe('buildFlowGraphWithLayout', () => {
    it('maps trace result into React Flow nodes/edges', () => {
        const graph = buildFlowGraphWithLayout(sample, false, 'network');
        expect(graph.nodes.length).toBe(3);
        expect(graph.edges.length).toBe(2);
        expect(graph.nodes[0].data?.label).toContain('OLT');
    });

    it('supports linear layout', () => {
        const graph = buildFlowGraphWithLayout(sample, false, 'linear');
        expect(graph.nodes.length).toBe(3);
        expect(graph.edges.length).toBe(2);
    });
});
