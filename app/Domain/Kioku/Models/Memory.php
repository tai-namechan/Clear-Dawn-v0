<?php

namespace App\Domain\Kioku\Models;

use App\Domain\Kioku\Embedding\VectorStore;
use App\Domain\Kioku\MemoryStatus;
use App\Domain\Shared\Models\BelongsToUser;
use Database\Factories\Domain\Kioku\MemoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * キオクの記憶1件。raw_content（原文）は作成後に変えない。
 *
 * 処理状態は MemoryStatus を参照する。検索・手紙・ベクトル生成の対象を選ぶ条件は、
 * このモデルのスコープ（ready / recallable / visible）にまとめてある。
 *
 * @property string $id
 * @property int $user_id
 * @property string|null $client_capture_id
 * @property string $source_type
 * @property string|null $raw_kind
 * @property string|null $capture_channel
 * @property string|null $memory_type
 * @property string $title
 * @property string|null $raw_content
 * @property string|null $transcript_text
 * @property string|null $summary
 * @property array<string, mixed>|null $structured_data
 * @property list<string>|null $tags
 * @property Carbon $captured_at
 * @property int $importance
 * @property bool $sensitive
 * @property string $status
 * @property string|null $transcription_status
 * @property int $referenced_count
 * @property Carbon|null $last_referenced_at
 * @property Carbon|null $last_delivered_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'client_capture_id',
    'source_type',
    'raw_kind',
    'capture_channel',
    'memory_type',
    'title',
    'raw_content',
    'transcript_text',
    'summary',
    'structured_data',
    'tags',
    'captured_at',
    'importance',
    'sensitive',
    'status',
    'transcription_status',
    'referenced_count',
    'last_referenced_at',
    'last_delivered_at',
])]
class Memory extends Model
{
    /** @use HasFactory<MemoryFactory> */
    use BelongsToUser, HasFactory, HasUlids;

    /**
     * Explicit escape hatch for admin/data-repair paths only
     * (docs/product/kioku-quick-capture.md §5). Prefer permitRawContentRepair()
     * over assigning this flag directly.
     */
    public bool $allowRawContentMutation = false;

    /**
     * Opt in to a one-off raw_content repair update. Never used in normal flows.
     */
    public function permitRawContentRepair(): static
    {
        $this->allowRawContentMutation = true;

        return $this;
    }

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'importance' => 3,
        'sensitive' => false,
        'status' => MemoryStatus::Captured->value,
        'referenced_count' => 0,
    ];

    protected static function booted(): void
    {
        // raw_content is the canonical raw for manual/url memories and must
        // survive every downstream process. Guards Eloquent updates only;
        // query-builder UPDATEs bypass model events and must not touch it.
        static::updating(function (Memory $memory): void {
            if ($memory->isDirty('raw_content') && ! $memory->allowRawContentMutation) {
                throw new LogicException(
                    'Memory raw_content is immutable after creation. '
                    .'Set allowRawContentMutation for explicit data repair only.',
                );
            }
        });

        static::updated(function (Memory $memory): void {
            if ($memory->wasChanged('sensitive') && $memory->sensitive === true) {
                app(VectorStore::class)
                    ->deleteForMemory($memory->id, (int) $memory->user_id);
            }
        });

        static::deleting(function (Memory $memory): void {
            $memory->assets()->get()->each(
                fn (MemoryAsset $asset) => $asset->delete(),
            );
        });

        $bumpVersion = function (Memory $memory): void {
            DB::table('users')
                ->where('id', $memory->user_id)
                ->increment('memory_version');
        };

        static::created($bumpVersion);
        static::updated(function (Memory $memory) use ($bumpVersion): void {
            if ($memory->wasChanged(['status', 'sensitive', 'tags', 'summary', 'title'])) {
                $bumpVersion($memory);
            }
        });
        static::deleted($bumpVersion);
    }

    /** コンシェルジュ手紙から作られた記憶の source_type。思い出す対象（recallable）から外す。 */
    public const SOURCE_KIOKU_LETTER = 'kioku_letter';

    /**
     * AI 整理まで完了した記憶だけに絞る。
     *
     * @param  Builder<Memory>  $query
     * @return Builder<Memory>
     */
    public function scopeReady(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), MemoryStatus::Ready->value);
    }

    /**
     * 一覧・検索に出す記憶（アーカイブ以外）に絞る。
     *
     * @param  Builder<Memory>  $query
     * @return Builder<Memory>
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), '!=', MemoryStatus::Archived->value);
    }

    /**
     * 思い出す対象（検索・AI 相談の文脈・手紙の候補・検索用ベクトル）にしてよい記憶に絞る。
     * isRecallable() と同じ条件。
     *
     * @param  Builder<Memory>  $query
     * @return Builder<Memory>
     */
    public function scopeRecallable(Builder $query): Builder
    {
        return $query
            ->ready()
            ->where($query->qualifyColumn('sensitive'), false)
            ->where($query->qualifyColumn('source_type'), '!=', self::SOURCE_KIOKU_LETTER);
    }

    /**
     * AI 整理まで完了しているか。
     */
    public function isReady(): bool
    {
        return $this->status === MemoryStatus::Ready->value;
    }

    /**
     * 思い出す対象にしてよいか。整理完了で、機密でなく、手紙由来でない記憶だけ。
     * （機密の記憶を検索・文脈・ベクトルに使うと、別の画面や AI 経由で内容が漏れ得る。
     * 手紙由来の記憶を含めると、手紙が手紙を引用する循環になる。）
     */
    public function isRecallable(): bool
    {
        return $this->isReady()
            && ! $this->sensitive
            && $this->source_type !== self::SOURCE_KIOKU_LETTER;
    }

    protected static function newFactory(): MemoryFactory
    {
        return MemoryFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'structured_data' => 'array',
            'tags' => 'array',
            'captured_at' => 'datetime',
            'importance' => 'integer',
            'sensitive' => 'boolean',
            'referenced_count' => 'integer',
            'last_referenced_at' => 'datetime',
            'last_delivered_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<MemoryLink, $this>
     */
    public function outgoingLinks(): HasMany
    {
        return $this->hasMany(MemoryLink::class, 'from_memory_id');
    }

    /**
     * @return HasMany<MemoryAsset, $this>
     */
    public function assets(): HasMany
    {
        return $this->hasMany(MemoryAsset::class);
    }

    public function audioAsset(): ?MemoryAsset
    {
        return $this->assets()->where('kind', MemoryAsset::KIND_AUDIO_ORIGINAL)->first();
    }

    /**
     * Text the enrichment pipeline should analyze: transcript for audio,
     * raw_content otherwise. Prefers raw_kind; falls back to source_type.
     */
    public function enrichmentSourceText(): ?string
    {
        if ($this->isAudioRaw()) {
            return $this->transcript_text;
        }

        return $this->raw_content;
    }

    public function isAudioRaw(): bool
    {
        if ($this->raw_kind === 'audio') {
            return true;
        }

        return $this->raw_kind === null && $this->source_type === 'voice';
    }

    public function resolvedRawKind(): ?string
    {
        if ($this->raw_kind !== null) {
            return $this->raw_kind;
        }

        return match ($this->source_type) {
            'manual', self::SOURCE_KIOKU_LETTER => 'text',
            'url' => 'url',
            'voice' => 'audio',
            default => null,
        };
    }
}
