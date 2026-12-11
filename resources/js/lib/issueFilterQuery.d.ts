export interface IssueFilterValues {
    q: string | null;
    status: string[];
    life_area: string | null;
    goal: string | null;
    due: string | null;
    priority: string | null;
    archived: boolean;
}

export function issueFilterQuery(
    filters: IssueFilterValues,
): Record<string, string | string[] | number>;
