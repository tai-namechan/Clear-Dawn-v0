/**
 * ChatGPT / Claude に渡す、計画ファイルの書き方の説明（docs/product/plan-import.md）。
 * 例は resources/plan-import/example.json（サーバーが渡す）をそのまま使い、仕様と食い違わないようにする。
 */
export function planImportInstructions(example: string): string {
    return [
        'Clear Dawn（記録アプリ）に取り込む計画を作ってください。',
        '出力は次の形式の JSON だけにしてください（前後に説明文やコードブロックの記号を付けない）。',
        '',
        '- 先頭に "format": "clear-dawn-plan" と "version": 1',
        '- program: name（計画の名前・必須）, purpose（目的）, design_philosophy（考え方）',
        '- schedule: starts_on / ends_on（YYYY-MM-DD）。週 n の開始日は starts_on + 7×(n−1) 日',
        '- items: 種目の一覧 { key（英数字と -）, name, category（strength / baseball / mobility / care / music / study / life / other）, tracking（weight_reps / reps / duration / distance / check / count / text） }',
        '- weeks: 1 から順に { number, intent（その週のねらい） }',
        '- phases: { name, intent（base / deload / intensify / taper / test）, weeks: [週番号] }。すべての週がちょうど 1 つのフェーズに入る',
        '- days: { code, name, assignment（weekday_fixed＝曜日固定 / sequential＝順番 / fallback＝短縮版）, weekday（1=月〜7=日。曜日固定のとき必須）, minutes: [最短, 最長], steps }',
        '- steps: { name, kind（preparation / movement / power / throwing / strength / accessory / arm_care / conditioning / cooldown / technique / reading / repertoire / review）, items }',
        '- steps の items: { item（items の key）, sets, reps, amount: { value, unit }, load: { value, unit }, cues（ポイント）, ref（週ごとに指示を変える種目だけ、英数字の名前） }',
        '- week_prescriptions: 週ごとに変わる指示 { week, ref, fixed_load, load_unit, sets, reps, intent, note }',
        '- constraints: 守るルール { key, description }',
        '- 同じ種目（ref）の重量の単位は 1 つにそろえる（kg と bpm を混ぜない）。単位は空にしない',
        '- 小数は、量・重量は 2 桁まで、percent_of_reference は 4 桁まで、rpe は 1 桁まで',
        '- items の name は重複させない。key・code・ref は大文字小文字だけが違う名前にしない',
        '- ここに書いていない項目は保存されないので、足さない',
        '- 個人を特定できる情報（名前・連絡先など）は入れない',
        '',
        '例:',
        example.trim(),
        '',
        '私の希望:',
        '',
    ].join('\n');
}
