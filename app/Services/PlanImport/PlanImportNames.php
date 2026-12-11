<?php

namespace App\Services\PlanImport;

use Normalizer;

/**
 * 取り込みで使う名前の扱い（照合と、重ならない名前づけ）。
 *
 * 照合は PHP の中だけで行い、DB の照合順序（MySQL は大文字小文字を区別しない、SQLite は区別する）に任せない。
 */
final class PlanImportNames
{
    /** programs.name / routine_items.name の長さ（string 列） */
    public const MAX_LENGTH = 255;

    /**
     * 照合用にそろえる: 全角半角（NFKC）・大文字小文字・前後の空白・連続する空白の違いを無視する。
     */
    public static function normalize(string $name): string
    {
        $normalized = class_exists(Normalizer::class)
            ? (string) Normalizer::normalize($name, Normalizer::FORM_KC)
            : mb_convert_kana($name, 'asKV');

        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $normalized)));
    }

    /**
     * 「名前（n）」を作る。255 文字を超えるときは、元の名前の末尾を削って収める（「（n）」は残す）。
     */
    public static function withSuffix(string $name, int $number): string
    {
        $suffix = "（{$number}）";

        return mb_substr($name, 0, self::MAX_LENGTH - mb_strlen($suffix)).$suffix;
    }
}
