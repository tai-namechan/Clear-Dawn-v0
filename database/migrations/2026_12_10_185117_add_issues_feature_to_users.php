<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 機能「課題管理（issues）」を足す（ADR-0014 §0）。
 *
 * 以前の 4 機能をすべて選んでいた利用者には課題管理も足す（全部を使う人）。
 * 一部だけを選んでいた利用者の設定は変えない（あとから設定 > 機能で足せる）。未選択の利用者（null）は触らない。
 */
return new class extends Migration
{
    private const PREVIOUS_ALL = ['today', 'meals', 'condition', 'practice'];

    public function up(): void
    {
        DB::table('users')->whereNotNull('features')->orderBy('id')->chunkById(500, function ($users): void {
            foreach ($users as $user) {
                $features = json_decode((string) $user->features, true);

                if (! is_array($features) || array_diff(self::PREVIOUS_ALL, $features) !== [] || in_array('issues', $features, true)) {
                    continue;
                }

                DB::table('users')->where('id', $user->id)->update([
                    'features' => json_encode(['today', 'issues', 'practice', 'meals', 'condition']),
                ]);
            }
        });
    }

    public function down(): void
    {
        DB::table('users')->whereNotNull('features')->orderBy('id')->chunkById(500, function ($users): void {
            foreach ($users as $user) {
                $features = json_decode((string) $user->features, true);

                if (! is_array($features) || ! in_array('issues', $features, true)) {
                    continue;
                }

                DB::table('users')->where('id', $user->id)->update([
                    'features' => json_encode(array_values(array_diff($features, ['issues']))),
                ]);
            }
        });
    }
};
