<?php

namespace App\Services\IssueImport;

use JsonException;

/**
 * 取り込む課題のファイル（JSON か CSV。docs/product/issue-import.md）を、検証できる同じ形にする。
 *
 * - `{` で始まれば JSON、それ以外は CSV として読む。
 * - CSV は 1 行目が見出し。空のセルは「書いていない」（項目を作らない）。値は文字列のまま読む（式として扱わない）。
 * - CSV のエラーの場所は「3行目」のように行番号で返す（paths）。
 * - 大きく壊れたファイルでも読む量を抑える（エラーは IssueImportValidator::MAX_ERRORS 件まで、課題は上限を 1 件超えたところまで）。
 */
final class IssueImportReader
{
    /** CSV で読む見出し（この順に限らない） */
    public const CSV_COLUMNS = ['key', 'parent', 'title', 'status', 'description', 'starts_on', 'due_on', 'priority', 'estimate_minutes'];

    /**
     * @return array{data: mixed, paths: list<string>|null, errors: list<string>, warnings: list<string>}
     *                                                                                                    paths は課題ごとの場所の名前（CSV の行番号。JSON なら null で issues[n] を使う）
     */
    public function read(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;

        if (str_starts_with(ltrim($text), '{') || str_starts_with(ltrim($text), '[')) {
            try {
                return ['data' => json_decode($text, true, 64, JSON_THROW_ON_ERROR), 'paths' => null, 'errors' => [], 'warnings' => []];
            } catch (JsonException $exception) {
                return ['data' => null, 'paths' => null, 'errors' => ['JSON として読めません（'.$exception->getMessage().'）。AI の出力の前後に説明文が混ざっていないか確かめてください。'], 'warnings' => []];
            }
        }

        return $this->readCsv($text);
    }

    /**
     * @return array{data: mixed, paths: list<string>|null, errors: list<string>, warnings: list<string>}
     */
    private function readCsv(string $text): array
    {
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            return ['data' => null, 'paths' => null, 'errors' => ['ファイルを読めませんでした'], 'warnings' => []];
        }

        fwrite($stream, $text);
        rewind($stream);

        $line = 1;
        $header = null;
        $issues = [];
        $paths = [];
        $errors = [];
        $warnings = [];

        // 読む量に上限を置く（エラーは 50 件まで、課題は上限を 1 件超えたら止める。超えたことは検証で伝える）。
        while (count($errors) < IssueImportValidator::MAX_ERRORS && count($issues) <= IssueImportValidator::MAX_ISSUES) {
            $start = (int) ftell($stream);
            $record = fgetcsv($stream, escape: '');

            if ($record === false) {
                break;
            }

            $recordLine = $line;
            // 引用符の中の改行を含めて、この記録が何行あったかを数える（次の記録の行番号を合わせる）。
            $line += max(1, substr_count(substr($text, $start, (int) ftell($stream) - $start), "\n"));

            if ($record === [null] || array_filter($record, fn (?string $cell): bool => $cell !== null && trim($cell) !== '') === []) {
                continue;
            }

            if ($header === null) {
                $header = array_map(fn (?string $cell): string => trim((string) $cell), $record);
                $errors = [...$errors, ...$this->headerErrors($header)];

                foreach (array_diff($header, self::CSV_COLUMNS) as $unknown) {
                    $warnings[] = "列 {$unknown}: この形式にない項目のため、保存されません";
                }

                if ($errors !== []) {
                    break;
                }

                continue;
            }

            if (count($record) !== count($header)) {
                $errors[] = "{$recordLine}行目: 列の数（".count($record).'）が見出し（'.count($header).'）と合いません';

                continue;
            }

            $issue = [];

            foreach ($header as $index => $column) {
                $value = $record[$index] ?? null;

                if (! in_array($column, self::CSV_COLUMNS, true) || $value === null || trim($value) === '') {
                    continue;
                }

                $issue[$column] = $column === 'estimate_minutes' && preg_match('/^\s*\d+\s*$/', $value) === 1 ? (int) $value : $value;
            }

            $issues[] = $issue;
            $paths[] = "{$recordLine}行目";
        }

        fclose($stream);

        if ($header === null) {
            $errors[] = '1 行目に見出し（title,status など）を書いてください';
        }

        return [
            'data' => $errors === [] ? ['format' => IssueImportValidator::FORMAT, 'version' => 1, 'issues' => $issues] : null,
            'paths' => $paths,
            'errors' => $errors,
            'warnings' => array_slice($warnings, 0, IssueImportValidator::MAX_WARNINGS),
        ];
    }

    /**
     * @param  list<string>  $header
     * @return list<string>
     */
    private function headerErrors(array $header): array
    {
        $errors = [];

        foreach (array_count_values($header) as $column => $count) {
            if ($count > 1) {
                $errors[] = "1行目: 見出し {$column} が重複しています";
            }
        }

        foreach (['title', 'status'] as $required) {
            if (! in_array($required, $header, true)) {
                $errors[] = "1行目: 見出しに {$required} がありません（必須）";
            }
        }

        return $errors;
    }
}
