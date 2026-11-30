export type GenerationInput = {
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
};
export type EstimateRange = {
    min: { charge: string };
    max: { charge: string };
};
export type EstimateState =
    | { kind: 'idle' }
    | { kind: 'loading' }
    | { kind: 'error' }
    | { kind: 'ready'; range: EstimateRange };
export type EventRow = {
    type: string;
    outcome_label: string;
    source: 'webhook' | 'poll';
    deliveries: number;
    first_received_at: string;
    last_received_at: string;
};
export type Receipt = {
    lines: {
        label: string;
        tokens: number;
        rate: string | null;
        amount: string | null;
    }[];
    subtotal: string | null;
    rounding: string | null;
    charged: string;
};
export type GenerationRecord = {
    id: string;
    short_id: string;
    status:
        | 'pending'
        | 'submitting'
        | 'queued'
        | 'processing'
        | 'succeeded'
        | 'failed';
    label: string;
    is_final: boolean;
    is_in_flight: boolean;
    prompt: string;
    size: string;
    quality: string;
    reference_count: number;
    estimate: {
        min: string;
        max: string;
        min_cents: number;
        max_cents: number;
    };
    charge: { cents: number; formatted: string } | null;
    marker: {
        basis_points: number;
        verdict: 'within' | 'below' | 'above';
    } | null;
    receipt: Receipt | null;
    image:
        | { kind: 'stored' | 'provider'; url: string }
        | { kind: 'expired' | 'none'; url: null };
    error: { code: string | null; message: string | null } | null;
    created_at: string;
    completed_at: string | null;
    events: EventRow[];
};
export type GenerationPage = {
    data: GenerationRecord[];
    links: { prev: string | null; next: string | null };
};
