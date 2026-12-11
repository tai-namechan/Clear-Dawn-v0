/** 課題管理（ADR-0014 Stage 3）の画面で使う形。サーバーの IssuePresenter / GetIssueDetailQuery と対応する。 */

export interface IssueRow {
    id: string;
    key: string;
    title: string;
    status: string;
    statusLabel: string;
    parentId: string | null;
    lifeArea: { id: string; name: string } | null;
    goal: { id: string; name: string } | null;
    startsOn: string | null;
    dueOn: string | null;
    priority: string | null;
    estimateMinutes: number | null;
    archived: boolean;
    updatedAt: string | null;
}

export interface IssueListItem extends IssueRow {
    /** 自分が検索条件に合うか（false は、条件に合う子のために出した親） */
    matched: boolean;
    childCount: number;
    children: IssueRow[];
}

export interface IssueFormOptions {
    statuses: { value: string; label: string }[];
    lifeAreas: { id: string; name: string }[];
    goals: { id: string; name: string }[];
    parents: { id: string; label: string }[];
    canHaveParent: boolean;
}

/** 絞り込みに使う選択肢（一覧以外の画面。GetIssueDetailQuery::filterOptions） */
export type IssueFilterOptions = Pick<
    IssueFormOptions,
    'statuses' | 'lifeAreas'
>;

export interface IssueFilters {
    q: string | null;
    status: string[];
    life_area: string | null;
    goal: string | null;
    due: 'none' | 'overdue' | null;
    priority: 'none' | null;
    archived: boolean;
}

export interface IssueDetail extends IssueRow {
    description: string | null;
    revision: number;
    createdAt: string | null;
    parent: { id: string; key: string; title: string } | null;
    children: {
        id: string;
        key: string;
        title: string;
        status: string;
        statusLabel: string;
        dueOn: string | null;
        archived: boolean;
    }[];
    comments: {
        id: string;
        body: string | null;
        deleted: boolean;
        revision: number;
        edited: boolean;
        createdAt: string | null;
    }[];
    history: {
        id: string;
        action: string;
        actionLabel: string;
        changes: { field: string; from: string | null; to: string | null }[];
        recordedAt: string;
    }[];
}
