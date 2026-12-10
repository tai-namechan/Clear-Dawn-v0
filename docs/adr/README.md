# ADR（Architecture Decision Records）

設計・技術に関する確定した意思決定を記録する。
[roadmap.md](../roadmap.md) の未決定事項が確定するたびに、連番で追加する。

## 一覧

| # | タイトル | 状態 |
|---|---|---|
| [0001](./0001-ulid-primary-keys.md) | 新規ドメインテーブルの主キーに ULID を採用する（users は BIGINT 維持） | 承認済み |
| [0002](./0002-user-scoped-single-user-domain.md) | user_id スコープ・シングルユーザードメインとする | 承認済み |
| [0003](./0003-single-top-matrix-without-history.md) | TOP Matrix はユーザーごと 1 つ・履歴を持たない | 承認済み |
| [0004](./0004-ui-built-with-html-css-vue.md) | UI は画像一枚に頼らず HTML/CSS/Vue で構成する | 承認済み |
| [0005](./0005-query-service-eloquent-layering.md) | Query / Service / Eloquent レイヤリング（Repository 不採用） | 承認済み |
| [0006](./0006-training-system-plan-run-snapshot.md) | プラン/実行の分離と2段スナップショット（旧 Training System） | 承認済み |
| [0007](./0007-routine-system-conversion.md) | Training System から Routine System への転換（汎用化と命名） | 承認済み |
| [0008](./0008-condition-records-hybrid-schema.md) | 記録系ハイブリッドスキーマ（メトリクス汎用 + 食事専用） | 承認済み |
| [0009](./0009-meal-records-snapshot.md) | 食事記録の栄養スナップショット | 承認済み |
| [0010](./0010-yoyu-money-margin-domain.md) | 「お金の余裕」をヨユウの意思決定支援ドメインとして実装する | 承認済み |
| [0011](./0011-five-data-kinds-and-rule-engine.md) | 5データ種の分離と決定論ルールエンジン | 承認済み |
| [0012](./0012-program-layer-on-routine-engine.md) | ルーティンエンジン上のプログラム層（版管理・DAYテンプレート・プラン生成） | 承認済み |
| [0013](./0013-yoyu-money-ui-information-architecture.md) | ヨユウ「お金の余裕」UI 情報設計再編 | 承認済み |
| [0014](./0014-planning-and-issue-boundaries-proposed.md) | 3 システムの境界、課題・活動・時刻の分離、入力境界の共通化 | 方向性承認済み（Stage 3 の項目は採用、他は提案） |

## フォーマット

各 ADR は以下の構成で書く。

- **状態**: 提案 / 承認済み / 廃止（廃止時は後継 ADR を記す）
- **文脈**: なぜこの判断が必要になったか
- **決定**: 何を決めたか
- **理由**: 決定の根拠
- **影響**: この決定が及ぼす制約・波及
