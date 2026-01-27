import type { Node, Edge } from 'reactflow';
import type { TraceResult, TraceNode, TraceEdge, TraceStep } from './types';

const NODE_WIDTH = 220;
const NODE_HEIGHT = 70;
const LEVEL_GAP = 160;
const COLUMN_GAP = 260;

function buildAdjacency(edges: TraceEdge[]): Map<string, Set<string>> {
    const adj = new Map<string, Set<string>>();
    edges.forEach((edge) => {
        const a = edge.source;
        const b = edge.target;
        if (!adj.has(a)) adj.set(a, new Set());
        if (!adj.has(b)) adj.set(b, new Set());
        adj.get(a)?.add(b);
        adj.get(b)?.add(a);
    });
    return adj;
}

function computeLevels(result: TraceResult): Map<string, number> {
    const levels = new Map<string, number>();
    const start = result.steps[0]?.from?.id || result.nodes[0]?.id;
    if (!start) return levels;

    const adj = buildAdjacency(result.edges);
    const queue: string[] = [start];
    levels.set(start, 0);

    while (queue.length) {
        const current = queue.shift();
        if (!current) break;
        const level = levels.get(current) ?? 0;
        const neighbors = Array.from(adj.get(current) ?? []);
        neighbors.forEach((neighbor) => {
            if (!levels.has(neighbor)) {
                levels.set(neighbor, level + 1);
                queue.push(neighbor);
            }
        });
    }

    return levels;
}

function layoutNodes(nodes: TraceNode[], levels: Map<string, number>): Node[] {
    const byLevel = new Map<number, TraceNode[]>();
    nodes.forEach((node) => {
        const metaLevel =
            typeof node.meta?.level === 'number' ? (node.meta?.level as number) : null;
        const level = metaLevel ?? (levels.get(node.id) ?? 0);
        if (!byLevel.has(level)) byLevel.set(level, []);
        byLevel.get(level)?.push(node);
    });

    const flowNodes: Node[] = [];
    Array.from(byLevel.entries())
        .sort((a, b) => a[0] - b[0])
        .forEach(([level, group]) => {
            group.forEach((node, index) => {
                flowNodes.push({
                    id: node.id,
                    type: 'trace',
                    data: node,
                    position: {
                        x: index * COLUMN_GAP,
                        y: level * LEVEL_GAP,
                    },
                    width: NODE_WIDTH,
                    height: NODE_HEIGHT,
                });
            });
        });

    return flowNodes;
}

function bundleGraph(result: TraceResult, levels: Map<string, number>) {
    const bundleMin = 4;
    const bundles = new Map<number, string>();
    const bundledNodes: TraceNode[] = [];

    const byLevel = new Map<number, TraceNode[]>();
    result.nodes.forEach((node) => {
        const level = levels.get(node.id) ?? 0;
        if (!byLevel.has(level)) byLevel.set(level, []);
        byLevel.get(level)?.push(node);
    });

    byLevel.forEach((nodes, level) => {
        if (nodes.length < bundleMin) {
            bundledNodes.push(...nodes);
            return;
        }
        const bundleId = `bundle-${level}`;
        bundles.set(level, bundleId);
        bundledNodes.push({
            id: bundleId,
            type: 'BUNDLE',
            label: `${nodes.length} hops`,
            meta: { count: nodes.length, level },
        });
    });

    const bundledEdges: TraceEdge[] = [];
    const edgeKey = new Set<string>();
    result.edges.forEach((edge) => {
        const sourceLevel = levels.get(edge.source) ?? 0;
        const targetLevel = levels.get(edge.target) ?? 0;
        const source = bundles.get(sourceLevel) || edge.source;
        const target = bundles.get(targetLevel) || edge.target;
        if (source === target) return;
        const key = `${source}-${target}`;
        if (edgeKey.has(key)) return;
        edgeKey.add(key);
        bundledEdges.push({
            ...edge,
            id: `${edge.id}-bundle-${sourceLevel}-${targetLevel}`,
            source,
            target,
            label: edge.label,
        });
    });

    return { nodes: bundledNodes, edges: bundledEdges };
}

export function buildFlowGraph(result: TraceResult, bundle: boolean) {
    return buildFlowGraphWithLayout(result, bundle, 'network');
}

function buildLinearGraph(steps: TraceStep[]) {
    const nodes = new Map<string, TraceNode>();
    const order: string[] = [];
    const edges: TraceEdge[] = [];

    steps.forEach((step) => {
        if (!step.from || !step.to) {
            return;
        }
        if (!nodes.has(step.from.id)) {
            nodes.set(step.from.id, step.from);
            order.push(step.from.id);
        }
        if (!nodes.has(step.to.id)) {
            nodes.set(step.to.id, step.to);
            order.push(step.to.id);
        }
        edges.push({
            id: step.id,
            source: step.from.id,
            target: step.to.id,
            label: step.label,
            kind: step.kind,
            meta: step.meta,
        });
    });

    const flowNodes: Node[] = [];
    order.forEach((nodeId, idx) => {
        const node = nodes.get(nodeId);
        if (!node) {
            return;
        }
        flowNodes.push({
            id: node.id,
            type: 'trace',
            data: node,
            position: { x: idx * COLUMN_GAP, y: 0 },
            width: NODE_WIDTH,
            height: NODE_HEIGHT,
        });
    });

    const flowEdges: Edge[] = edges.map((edge) => ({
        id: edge.id,
        source: edge.source,
        target: edge.target,
        label: edge.label,
        data: edge,
        animated: edge.kind === 'split',
        style: {
            stroke: edge.kind === 'split' ? '#0ea5e9' : '#334155',
        },
        labelBgStyle: { fill: '#0f172a', color: '#e2e8f0', fillOpacity: 0.85 },
        labelBgPadding: [6, 2],
        labelBgBorderRadius: 6,
    }));

    return { nodes: flowNodes, edges: flowEdges };
}

export function buildFlowGraphWithLayout(
    result: TraceResult,
    bundle: boolean,
    layout: 'network' | 'linear',
) {
    if (!result.nodes.length) {
        return { nodes: [], edges: [] };
    }

    if (layout === 'linear' && result.steps.length) {
        return buildLinearGraph(result.steps);
    }

    const levels = computeLevels(result);
    const graph = bundle ? bundleGraph(result, levels) : result;
    const flowNodes = layoutNodes(graph.nodes, levels);

    const flowEdges: Edge[] = graph.edges.map((edge) => ({
        id: edge.id,
        source: edge.source,
        target: edge.target,
        label: edge.label,
        data: edge,
        animated: edge.kind === 'split',
        style: {
            stroke: edge.kind === 'split' ? '#0ea5e9' : '#334155',
        },
        labelBgStyle: { fill: '#0f172a', color: '#e2e8f0', fillOpacity: 0.85 },
        labelBgPadding: [6, 2],
        labelBgBorderRadius: 6,
    }));

    return { nodes: flowNodes, edges: flowEdges };
}
