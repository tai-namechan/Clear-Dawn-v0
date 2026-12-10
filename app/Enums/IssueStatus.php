<?php

namespace App\Enums;

/**
 * 課題の状態（docs/product/screens/issues-proposal.md §3）。8 値で固定し、全値の間を手動で変えられる。
 * 作業予定の状態（予定・実行中・完了など）とは別のもの。
 */
enum IssueStatus: string
{
    case InProgress = 'in_progress';
    case AwaitingReview = 'awaiting_review';
    case Completed = 'completed';
    case Ongoing = 'ongoing';
    case Idea = 'idea';
    case OnHold = 'on_hold';
    case NotStarted = 'not_started';
    case Unverified = 'unverified';

    public function label(): string
    {
        return match ($this) {
            self::InProgress => '進行中',
            self::AwaitingReview => '確認待ち',
            self::Completed => '完了',
            self::Ongoing => '継続',
            self::Idea => '構想',
            self::OnHold => '保留',
            self::NotStarted => '未着手',
            self::Unverified => '未確認',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $status): array => ['value' => $status->value, 'label' => $status->label()],
            self::cases(),
        );
    }
}
