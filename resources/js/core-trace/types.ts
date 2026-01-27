export type TraceNode = {
    id: string;
    type: string;
    label: string;
    meta?: Record<string, unknown>;
};

export type TraceEdge = {
    id: string;
    source: string;
    target: string;
    label: string;
    kind: string;
    meta?: Record<string, unknown>;
    flow?: string;
};

export type TraceStep = {
    id: string;
    kind: string;
    label: string;
    from: TraceNode | null;
    to: TraceNode | null;
    meta?: Record<string, unknown>;
    branch?: number | null;
};

export type TraceWarning = {
    code: string;
    message: string;
    node?: TraceNode;
    candidates?: { edge_id: string; node: TraceNode }[];
};

export type TraceResult = {
    nodes: TraceNode[];
    edges: TraceEdge[];
    steps: TraceStep[];
    warnings: TraceWarning[];
};

export type TraceOption = { id: number; label: string };

export type TraceOptions = {
    sites: TraceOption[];
    buildings: TraceOption[];
    closures: TraceOption[];
    splitters: TraceOption[];
    fibers: TraceOption[];
    odf_ports: TraceOption[];
    olt_ports: TraceOption[];
    box_ports: TraceOption[];
    terminal_ports: TraceOption[];
};
