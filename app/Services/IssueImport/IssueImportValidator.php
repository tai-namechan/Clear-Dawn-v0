<?php

namespace App\Services\IssueImport;

use App\Enums\IssueStatus;
use App\Http\Requests\Issues\IssueAttributesRequest;
use Carbon\CarbonImmutable;

/**
 * 取り込む課題（docs/product/issue-import.md）を検証し、登録できる形にそろえる。
 *
 * 全部を検証してエラーを集め、1 つでもあれば登録しない。エラーは「どこの・何が」を日本語で返す。
 * 場所は JSON なら `issues[2].status`、CSV なら `4行目.status`。
 */
final class IssueImportValidator
{
    public const FORMAT = 'clear-dawn-issues';

    /** @var list<int> */
    public const SUPPORTED_VERSIONS = [1];

    public const MAX_ISSUES = 500;

    public const MAX_ERRORS = 50;

    public const MAX_WARNINGS = 50;

    /** @var list<string> この形式（v1）で読む項目。ほかは保存しないので警告にする */
    private const KNOWN_ROOT_KEYS = ['format', 'version', 'issues'];

    /** @var list<string> */
    private const KNOWN_ISSUE_KEYS = ['key', 'parent', 'title', 'status', 'description', 'starts_on', 'due_on', 'priority', 'estimate_minutes'];

    /** @var list<string> */
    private array $errors = [];

    /** @var list<string> */
    private array $warnings = [];

    /** @var list<array{key: string|null, parent: string|null, attributes: array<string, mixed>}> */
    private array $issues = [];

    /**
     * @param  list<string>|null  $paths  課題ごとの場所の名前（CSV の行番号）。null なら issues[n]
     * @return list<string> エラー（なければ空）
     */
    public function validate(mixed $data, ?array $paths = null): array
    {
        $this->errors = [];
        $this->warnings = [];
        $this->issues = [];

        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            return ['ファイルの中身が JSON のオブジェクト（{ … }）ではありません'];
        }

        foreach (array_diff(array_keys($data), self::KNOWN_ROOT_KEYS) as $unknown) {
            $this->warnings[] = "{$unknown}: この形式にない項目のため、保存されません";
        }

        if (($data['format'] ?? null) !== self::FORMAT) {
            $this->error('format', '"'.self::FORMAT.'" と書いてください');
        }

        if (! in_array($data['version'] ?? null, self::SUPPORTED_VERSIONS, true)) {
            $this->error('version', '読める版は '.implode(', ', self::SUPPORTED_VERSIONS).' です');
        }

        $issues = $data['issues'] ?? null;

        if (! is_array($issues) || $issues === [] || ! array_is_list($issues)) {
            $this->error('issues', '課題を 1 つ以上、配列で書いてください');

            return $this->result();
        }

        if (count($issues) > self::MAX_ISSUES) {
            $this->error('issues', '課題は '.self::MAX_ISSUES.' 件までです');

            return $this->result();
        }

        $keys = [];

        foreach ($issues as $index => $issue) {
            $path = $paths[$index] ?? "issues[{$index}]";

            if (! is_array($issue) || ($issue !== [] && array_is_list($issue))) {
                $this->error($path, 'オブジェクトで書いてください');

                continue;
            }

            $this->issues[] = $this->validateIssue($issue, $path, $keys);
        }

        $this->validateParents($issues, $paths);

        return $this->result();
    }

    /**
     * 直前の validate() で見つけた、保存されない項目。
     *
     * @return list<string>
     */
    public function warnings(): array
    {
        return array_slice($this->warnings, 0, self::MAX_WARNINGS);
    }

    /**
     * 直前の validate() でエラーがなかったときの、登録できる形（並び順のまま）。
     *
     * @return list<array{key: string|null, parent: string|null, attributes: array<string, mixed>}>
     */
    public function issues(): array
    {
        return $this->errors === [] ? $this->issues : [];
    }

    /**
     * @param  array<string, mixed>  $issue
     * @param  array<string, string>  $keys  これまでの key（大文字小文字をそろえた値 => 元の値）。この課題の分を足す
     * @return array{key: string|null, parent: string|null, attributes: array<string, mixed>}
     */
    private function validateIssue(array $issue, string $path, array &$keys): array
    {
        foreach (array_diff(array_keys($issue), self::KNOWN_ISSUE_KEYS) as $unknown) {
            $this->warnings[] = "{$path}.{$unknown}: この形式にない項目のため、保存されません";
        }

        $key = $this->optionalKey($issue, 'key', $path);

        if ($key !== null) {
            $folded = mb_strtolower($key);

            if (array_key_exists($folded, $keys)) {
                $this->error("{$path}.key", $keys[$folded] === $key
                    ? "\"{$key}\" が重複しています"
                    : "\"{$key}\" は \"{$keys[$folded]}\" と大文字小文字しか違いません。別の名前にしてください");
            } else {
                $keys[$folded] = $key;
            }
        }

        $title = $issue['title'] ?? null;

        if (! is_string($title) || trim($title) === '') {
            $this->error("{$path}.title", 'タイトルを書いてください（必須）');
        } elseif (mb_strlen(trim($title)) > 255) {
            $this->error("{$path}.title", '255 文字以内にしてください');
        }

        $status = $this->status($issue['status'] ?? null);

        if ($status === null) {
            $labels = implode('・', array_map(fn (IssueStatus $case): string => $case->label(), IssueStatus::cases()));
            $this->error("{$path}.status", "{$labels} のどれかにしてください（必須）");
        }

        $startsOn = $this->optionalDate($issue, 'starts_on', $path);
        $dueOn = $this->optionalDate($issue, 'due_on', $path);

        if ($startsOn !== null && $dueOn !== null && $dueOn < $startsOn) {
            $this->error("{$path}.due_on", '期日は開始日以降にしてください');
        }

        $description = $this->optionalString($issue, 'description', $path, IssueAttributesRequest::MAX_DESCRIPTION);
        $priority = $this->optionalString($issue, 'priority', $path, 30);
        $estimate = $issue['estimate_minutes'] ?? null;

        if ($estimate !== null && (! is_int($estimate) || $estimate < 0 || $estimate > IssueAttributesRequest::MAX_ESTIMATE_MINUTES)) {
            $this->error("{$path}.estimate_minutes", '0〜'.IssueAttributesRequest::MAX_ESTIMATE_MINUTES.' の整数（分）にしてください');
            $estimate = null;
        }

        $parent = $issue['parent'] ?? null;

        return [
            'key' => $key,
            'parent' => is_string($parent) ? $parent : null,
            // 書いていない項目は入れない（登録するときに NULL のまま。既定値で埋めない）。
            'attributes' => array_filter([
                'title' => is_string($title) ? trim($title) : null,
                'status' => $status?->value,
                'description' => $description,
                'starts_on' => $startsOn,
                'due_on' => $dueOn,
                'priority' => $priority,
                'estimate_minutes' => $estimate,
            ], fn (mixed $value): bool => $value !== null),
        ];
    }

    /**
     * 親はファイルの中の key を指し、親の親は持てない（2 階層まで）。
     *
     * @param  list<mixed>  $issues
     * @param  list<string>|null  $paths
     */
    private function validateParents(array $issues, ?array $paths): void
    {
        $parentOf = [];

        foreach ($issues as $issue) {
            if (is_array($issue) && is_string($issue['key'] ?? null)) {
                $parentOf[mb_strtolower($issue['key'])] = is_string($issue['parent'] ?? null) ? $issue['parent'] : null;
            }
        }

        foreach ($issues as $index => $issue) {
            if (! is_array($issue) || ! array_key_exists('parent', $issue) || $issue['parent'] === null) {
                continue;
            }

            $path = ($paths[$index] ?? "issues[{$index}]").'.parent';
            $parent = $issue['parent'];

            if (! is_string($parent) || ! array_key_exists(mb_strtolower($parent), $parentOf)) {
                $this->error($path, '"'.(is_scalar($parent) ? (string) $parent : gettype($parent)).'" という key の課題はこのファイルにありません');

                continue;
            }

            if (is_string($issue['key'] ?? null) && mb_strtolower($issue['key']) === mb_strtolower($parent)) {
                $this->error($path, '自分自身を親にはできません');

                continue;
            }

            if ($parentOf[mb_strtolower($parent)] !== null) {
                $this->error($path, "\"{$parent}\" にも親があります。親子は 2 階層までです");
            }
        }
    }

    private function status(mixed $value): ?IssueStatus
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        foreach (IssueStatus::cases() as $case) {
            if ($value === $case->label() || $value === $case->value) {
                return $case;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $issue
     */
    private function optionalKey(array $issue, string $field, string $path): ?string
    {
        if (! array_key_exists($field, $issue) || $issue[$field] === null) {
            return null;
        }

        $value = $issue[$field];

        if (! is_string($value) || preg_match('/^[A-Za-z0-9_-]{1,50}$/', $value) !== 1) {
            $this->error("{$path}.{$field}", '英数字と - _ で 50 文字以内にしてください');

            return null;
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $issue
     */
    private function optionalString(array $issue, string $field, string $path, int $max): ?string
    {
        if (! array_key_exists($field, $issue) || $issue[$field] === null) {
            return null;
        }

        $value = $issue[$field];

        if (! is_string($value)) {
            $this->error("{$path}.{$field}", '文字列で書いてください');

            return null;
        }

        if (mb_strlen($value) > $max) {
            $this->error("{$path}.{$field}", "{$max} 文字以内にしてください");

            return null;
        }

        return trim($value) === '' ? null : $value;
    }

    /**
     * @param  array<string, mixed>  $issue
     */
    private function optionalDate(array $issue, string $field, string $path): ?string
    {
        if (! array_key_exists($field, $issue) || $issue[$field] === null) {
            return null;
        }

        $value = $issue[$field];

        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value)) !== 1) {
            $this->error("{$path}.{$field}", 'YYYY-MM-DD の形で書いてください');

            return null;
        }

        $value = trim($value);
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === null || $date->toDateString() !== $value) {
            $this->error("{$path}.{$field}", 'ありえない日付です');

            return null;
        }

        return $value;
    }

    private function error(string $path, string $message): void
    {
        $this->errors[] = "{$path}: {$message}";
    }

    /**
     * @return list<string>
     */
    private function result(): array
    {
        return array_slice($this->errors, 0, self::MAX_ERRORS);
    }
}
