export interface RoadmapRowInput {
    is_test: boolean;
    target_load: number | string | null;
    load_unit: string | null;
    percent_of_reference: string | number | null;
    reference_missing: boolean;
    target_blocks: number | null;
    target_amount: number | string | null;
    amount_unit: string | null;
    rpe_target: string | number | null;
    tempo: string | null;
    intent: string | null;
    note: string | null;
    item_note: string | null;
}

export function formatRoadmapLoad(row: RoadmapRowInput): {
    kind: 'test' | 'value' | 'none';
    text: string;
    detail: string | null;
};

export function formatRoadmapVolume(row: RoadmapRowInput): string;

export function formatRoadmapNotes(row: RoadmapRowInput): string[];
