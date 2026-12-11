/**
 * ChatGPT / Claude に渡す、課題ファイルの書き方の説明（docs/product/issue-import.md）。
 * 例は resources/issue-import/example.json（サーバーが渡す）をそのまま使い、仕様と食い違わないようにする。
 */
export function issueImportInstructions(example: string): string {
    return [
        'Clear Dawn（記録アプリ）の課題管理に取り込む課題を作ってください。下に書く作業を、取り組める大きさの課題に分解してください。',
        '出力は次の形式の JSON だけにしてください（前後に説明文やコードブロックの記号を付けない）。',
        '',
        '- 先頭に "format": "clear-dawn-issues" と "version": 1',
        '- issues: 課題の配列。1 件ずつ { title, status } は必須',
        '- title: 課題の名前（255 文字まで）',
        '- status: 進行中 / 確認待ち / 完了 / 継続 / 構想 / 保留 / 未着手 / 未確認 のどれか（まだ始めていなければ 未着手）',
        '- 親子は 2 階層まで: 親にする課題に key（英数字と - _）を付け、子の parent にその key を書く。子にさらに子は付けない',
        '- 任意: description（説明）, starts_on / due_on（YYYY-MM-DD。期日は開始日以降）, priority（優先度）, estimate_minutes（見積・分の整数）',
        '- わからない項目は書かない（日付・見積を推測で埋めない）。カテゴリーや担当者などの項目は足さない',
        '- 個人を特定できる情報（名前・連絡先など）は入れない',
        '',
        '例:',
        example.trim(),
        '',
        '分解したい作業:',
        '',
    ].join('\n');
}
