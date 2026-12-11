<?php

namespace App\Services\Issues;

use App\Models\IssueKeyCounter;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 課題キー（CD-000001）を利用者ごとに採番する。呼び出し側のトランザクションの中で使う。
 * 採番行を行ロックするので、同時に作っても番号は重ならない。登録が取り消されたときの欠番は許す。
 */
final class IssueKeyAllocator
{
    public const PREFIX = 'CD';

    public function next(User $user): string
    {
        // 初回は行がないので、重複を無視して作ってからロックする（同時の初回でも 1 行にそろう）。
        DB::table('issue_key_counters')->insertOrIgnore([
            'id' => (string) str()->ulid(),
            'user_id' => $user->id,
            'prefix' => self::PREFIX,
            'next_number' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $counter = IssueKeyCounter::query()
            ->where('user_id', $user->id)
            ->where('prefix', self::PREFIX)
            ->lockForUpdate()
            ->sole();

        $number = $counter->next_number;
        $counter->update(['next_number' => $number + 1]);

        return sprintf('%s-%06d', self::PREFIX, $number);
    }
}
