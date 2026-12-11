/**
 * 課題の検索条件を URL の query にする（一覧・ガントで共有。空の条件は送らない）。
 *
 * @param {import('./issueFilterQuery').IssueFilterValues} filters
 * @returns {Record<string, string | string[] | number>}
 */
export function issueFilterQuery(filters) {
    const query = {};

    if (filters.q) {
        query.q = filters.q;
    }

    if (filters.status.length > 0) {
        query.status = filters.status;
    }

    for (const key of ['life_area', 'goal', 'due', 'priority']) {
        if (filters[key]) {
            query[key] = filters[key];
        }
    }

    if (filters.archived) {
        query.archived = 1;
    }

    return query;
}
