import type { TraceOptions, TraceResult } from './types';

export type TraceRequest = {
    startType: string;
    startId: number;
    direction: 'downstream' | 'upstream';
    mode: 'single' | 'allBranches';
};

async function requestJson<T>(url: string): Promise<T> {
    const res = await fetch(url, {
        headers: {
            Accept: 'application/json',
        },
    });
    if (!res.ok) {
        const text = await res.text();
        throw new Error(text || 'Request failed');
    }
    return (await res.json()) as T;
}

export async function fetchTraceOptions(): Promise<TraceOptions> {
    return requestJson<TraceOptions>('/api/trace/options');
}

export async function fetchTrace(request: TraceRequest): Promise<TraceResult> {
    const params = new URLSearchParams({
        startType: request.startType,
        startId: String(request.startId),
        direction: request.direction,
        mode: request.mode,
    });
    return requestJson<TraceResult>(`/api/trace?${params.toString()}`);
}
