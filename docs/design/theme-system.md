# テーマシステム（2026-12-09 決定）

Clear Dawn は「毎日迷わず使えるか」を最優先にする。**画面の構成・操作方法・ボタンの位置は全テーマ共通**で、
利用者が着せ替えられるのは見た目（世界観）だけにする。

参考にした操作性: Things 3 のタスク整理、MacroFactor の記録導線、Strong の実行画面。

## テーマ

| テーマ | 見た目 | 状態 |
|---|---|---|
| **スタンダード（標準）** | 白・青・グレーの iOS らしいデザイン。視認性と操作性を最優先 | 既定。全画面に適用済み |
| エレガント | 紫系の大理石の背景と、上品な青紫のボタン（従来の Clear Dawn の雰囲気） | 未実装 |
| 季節 | 春は桜・夏は新緑・秋は紅葉・冬は雪景色。背景とアクセントを季節で自動変更。「季節に合わせる／好きな季節で固定」を選べる | 未実装（背景画像が必要） |
| スポーツ | 野球・サッカー・バスケットボールなどから選ぶ。競技のイラストやシルエットを背景にし、ボタンの配色も変える | 未実装（背景画像が必要） |
| 和モダン | 和紙・水墨画・生成り。以前の和風背景（`public/images/backgrounds/cd-wa-*`）を使う | トークンは用意済み（`data-cd-theme="wa"`。切り替えの画面は未実装） |

## スタンダードの色

| 用途 | トークン | 値 |
|---|---|---|
| メイン（主な操作・選んでいるもの） | `--cd-theme-accent` | `#0878DA` |
| メインの押した時 | `--cd-theme-accent-hover` | `#0665B8` |
| 画面の地 | `--cd-theme-bg` | `#F5F6F8` |
| カード | `--cd-theme-card` | `#FFFFFF` |
| 本文 | `--cd-theme-ink` | `#20242B` |
| 補足の文字 | `--cd-theme-sub` | `#5F6672`（地の上でも 4.5:1 以上） |
| 線 | `--cd-theme-line` / `--cd-theme-line-faint` | `#E3E6EA` / `#EEF0F3` |
| 選んでいる行 | `--cd-theme-selected` | `#EAF3FD` |
| 進み具合の溝 | `--cd-theme-track` | `#E6ECF3` |
| 見出しの書体 | `--cd-theme-title-font` | ゴシック（太字の大きな見出し） |

定義の正は `resources/css/clear-dawn-theme.css`。主なトークンの役割:

| まとまり | トークン |
|---|---|
| 地・カード | `--cd-theme-bg` / `-bg-veil` / `-card` / `-soft` / `-card-edge(-hover)` / `-card-shadow` / `-card-radius` / `-field` / `-tile(-hover)` |
| 線・文字 | `--cd-theme-line(-faint/-strong)` / `-ink` / `-sub` / `-faint` |
| 主な操作 | `--cd-theme-accent(-hover)` / `-accent-fill(-hover)`（塗り。グラデーションも可） / `-on-accent` / `-accent-soft` / `-accent-shadow` / `-focus-ring` / `-selected` / `-segment(-hover)` / `-track` |
| 飾り・段階の印 | `--cd-theme-highlight` / `-highlight-fill` / `-highlight-line` / `-highlight-ring` / `-highlight-ink`（スタンダードは主な色、和モダンは金） |
| 背景の上の操作 | `--cd-theme-control-bg(-hover)` / `-control-line` / `-control-shadow` / `-control-blur` |
| 枠 | `--cd-theme-header-bg` / `-nav-*`（下のナビ） / `-sidebar-*`（サイドバー。`-sidebar-decor` は星と月の飾りの表示） / `-offline-bg` |
| 書体 | `--cd-theme-title-font` / `-title-tracking` / `-wordmark-font` / `-wordmark-weight` / `-wordmark-tracking` |
| マトリクス・グラフ | `--cd-theme-matrix-*` / `--cd-theme-chart-*` |
| 意味を持つ色（変えない） | `--cd-sem-*` / `--cd-pfc-*` |

shadcn/ui の色（`--primary` など）と従来の `--cd-ink` / `--cd-primary` などは、`app.css` でこれらのトークンを指している。

## テーマで変えてよいもの・変えてはいけないもの

変えてよい（テーマごとに上書きする）:

- 背景画像・背景色
- ヘッダー・ボタン・選択状態の色（ヘッダー・メインボタン・選択中のタブは同じアクセント色で揃える）
- カードの装飾
- アイコンのアクセント色
- 見出しの書体

**変えない**（意味を持つ色。`--cd-sem-*` と PFC の色）:

- PFC（P たんぱく質・F 脂質・C 炭水化物）の区別
- エラー・警告・目標の超過
- 背景画像は薄く表示し、文字とボタンの読みやすさ（4.5:1）を保つ

## 実装の決まり

- **テーマごとに画面を別に作らない。** 同じコンポーネントを全テーマで使い、色や背景はトークン（CSS 変数）から取る。
- コンポーネントに色を直書きしない（`bg-white` などの固定色も使わない。`--cd-theme-card` などを使う）。
  `clear-dawn-hero.css` に色を直書きするとテストで落ちる（`tests/JavaScript/clearDawnHeroDesign.test.mjs`）。
  既存の `bg-white` はアプリ枠の中ではカードの色に置き換わる。
- 見出し・ロゴの書体は `font-title` / `font-wordmark`（テーマで変わる）を使い、`font-serif` は使わない。
- グラフ（ECharts）は CSS 変数を読めないため、`resources/js/lib/chartTheme.ts` にスタンダードの値を持つ
  （`--cd-theme-chart-*` と同じ値であることをテストで確かめる）。テーマの切り替えを作るときに、画面のトークンから読むようにする。
- テーマは `<html data-cd-theme="wa">` などの属性で、同じトークンを上書きして切り替える（属性を付けない状態がスタンダード。切り替えの基盤は未実装）。
- 下から出すシートなど、アプリの枠の外に描かれる部品でも効くよう、トークンは `:root` に置く。

## 開発の順番

1. **スタンダードを正式なデザイン基準として完成させる**（食事画面 → 今日・コンディション・実行/練習・共通のナビ）… 済み
2. テーマ切り替えの基盤（設定 > 外観。テーマのプレビューを並べ、選ぶと全画面にすぐ反映。利用者ごとに保存）
3. エレガント → 季節 → スポーツ → 和モダン の順に追加

テーマを変えても「今日」「食事」「コンディション」「実行・練習」の操作位置は変わらない。
