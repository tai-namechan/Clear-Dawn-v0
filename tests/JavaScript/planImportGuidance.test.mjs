import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    describePlanError,
    fixRequestForAi,
} from '../../resources/js/lib/planImportGuidance.mjs';

describe('plan import error places', () => {
    it('turns a JSON path into words a person can follow', () => {
        assert.deepEqual(
            describePlanError(
                'days[0].steps[1].items[2].item: "scal" という種目は items にありません',
            ),
            {
                place: 'DAY 1 › STEP 2 › 種目 3 の item',
                message: '"scal" という種目は items にありません',
            },
        );
    });

    it('keeps nested field names together', () => {
        assert.equal(
            describePlanError(
                'days[0].steps[0].items[0].amount.value: 小数は 2 桁までにしてください',
            ).place,
            'DAY 1 › STEP 1 › 種目 1 の amount.value',
        );
    });

    it('names weekly prescriptions and their field', () => {
        assert.equal(
            describePlanError(
                'week_prescriptions[1].load_unit: "scale-a" の単位は "bpm" です',
            ).place,
            '週ごとの指示 2 の load_unit',
        );
    });

    it('handles top-level fields, whole sections and errors without a place', () => {
        assert.equal(
            describePlanError('program.name: 文字列で書いてください（必須）')
                .place,
            'プログラム の name',
        );
        assert.equal(
            describePlanError('weeks: 週を 1 つ以上、配列で書いてください')
                .place,
            'weeks',
        );
        assert.deepEqual(
            describePlanError(
                'ファイルの中身が JSON のオブジェクト（{ … }）ではありません',
            ),
            {
                place: null,
                message:
                    'ファイルの中身が JSON のオブジェクト（{ … }）ではありません',
            },
        );
    });
});

describe('asking the AI to fix the file', () => {
    it('keeps the raw paths so the AI can find each place', () => {
        const text = fixRequestForAi([
            'week_prescriptions[1].load_unit: 単位をそろえてください',
        ]);

        assert.match(text, /さきほどの計画の JSONを/);
        assert.match(text, /すべて直したもの（同じ形式）だけを出してください/);
        assert.match(
            text,
            /^- week_prescriptions\[1\]\.load_unit: 単位をそろえてください$/m,
        );
    });
});

describe('issue import guidance', () => {
    it('names issues and CSV rows in plain words', () => {
        assert.equal(
            describePlanError('issues[1].status: 8 状態のどれかにしてください')
                .place,
            '課題 2 の status',
        );
        assert.equal(
            describePlanError('3行目.due_on: 期日は開始日以降にしてください')
                .place,
            '3行目.due_on',
        );
    });

    it('asks the AI about the issue file', () => {
        assert.match(
            fixRequestForAi(['issues[0].title: 必須'], '課題のファイル'),
            /^さきほどの課題のファイルを Clear Dawn に/,
        );
    });
});
