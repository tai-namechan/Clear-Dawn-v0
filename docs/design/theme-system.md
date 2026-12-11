# テーマシステム（2026-12-09 決定）

Clear Dawn は「毎日迷わず使えるか」を最優先にする。**画面の構成・操作方法・ボタンの位置は全テーマ共通**で、
利用者が着せ替えられるのは見た目（世界観）だけにする。

参考にした操作性: Things 3 のタスク整理、MacroFactor の記録導線、Strong の実行画面。

## テーマ

| テーマ | 見た目 | 状態 |
|---|---|---|
| **スタンダード（標準）** | 白・青・グレーの iOS らしいデザイン。視認性と操作性を最優先 | 既定。全画面に適用済み |
| エレガント | 白い大理石の背景・白いカード・青紫のボタン（グラデーション）・明朝の見出し。サイドバーは従来どおり（夜明けのグラデーションと星・月の飾り）。マトリクスは和モダンと同じ配色 | 選べる（`data-cd-theme="elegant"`） |
| 季節 | 春は桜（ピンク）・夏は青葉（緑）・秋は紅葉（朱）・冬は雪（氷の青）。背景と主な色を季節で変える。「季節に合わせる／好きな季節で固定」を選べる。季節に合わせるときは利用者のタイムゾーンの月で決める（春 3〜5 月・夏 6〜8 月・秋 9〜11 月・冬 12〜2 月） | 選べる（`data-cd-theme="season-…"`） |
| スポーツ | 野球（紺。赤は飾りの印だけ）・サッカー（芝の緑）・バスケットボール（ボールの橙）から選ぶ。競技の絵を背景にし、ボタンの配色も変える | 選べる（`data-cd-theme="sports-…"`） |
| 和モダン | 和紙・水墨画・生成り。背景は全画面で `cd-theme-japanese-modern-*`（竹と山・筆の円。以前の画面ごとの和紙の絵から差し替え）。サイドバーは生成り（月の飾りなし） | 選べる（`data-cd-theme="wa"`） |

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
| 地・カード | `--cd-theme-bg` / `-bg-veil` / `-bg-image-sp` / `-bg-image-pc`（縦長・横長の背景画像。768px 以上は横長） / `-card` / `-soft` / `-card-edge(-hover)` / `-card-shadow` / `-card-radius` / `-field` / `-tile(-hover)` |
| 線・文字 | `--cd-theme-line(-faint/-strong)` / `-ink` / `-sub` / `-faint` |
| 主な操作 | `--cd-theme-accent(-hover)` / `-accent-fill(-hover)`（塗り。グラデーションも可） / `-accent-image(-hover)`（共通のボタン部品の塗りに重ねるグラデーション。単色のテーマは `none`） / `-on-accent` / `-accent-soft` / `-accent-shadow` / `-focus-ring` / `-selected` / `-segment(-hover)` / `-track` |
| 飾り・段階の印 | `--cd-theme-highlight` / `-highlight-fill` / `-highlight-line` / `-highlight-ring` / `-highlight-ink`（スタンダードは主な色、和モダンは金） |
| 背景の上の操作 | `--cd-theme-control-bg(-hover)` / `-control-line` / `-control-shadow` / `-control-blur` |
| 枠 | `--cd-theme-header-bg` / `-header-ink` / `-header-sub`（スマホのヘッダー。サイドバーと同じ濃いテーマの色） / `-header-bg-pc` / `-header-ink-pc` / `-header-sub-pc`（PC のヘッダー。サイドバーより薄い色） / `-nav-*`（下のナビ） / `-sidebar-*`（サイドバー。`-sidebar-decor` は星と月の飾りの表示。従来の夜明けのサイドバーと星・月の飾りはエレガントだけ） / `-offline-bg` |
| 書体 | `--cd-theme-title-font` / `-title-tracking` / `-wordmark-font` / `-wordmark-weight` / `-wordmark-tracking` |
| マトリクス・グラフ | `--cd-theme-matrix-*`（表の文字はどのテーマでも手書き風の Zen Kurenaido） / `--cd-theme-chart-*`（`-chart-area` は折れ線の下の塗り） |
| 意味を持つ色（変えない） | `--cd-sem-*` / `--cd-pfc-*` |

shadcn/ui の色（`--primary` など）と従来の `--cd-ink` / `--cd-primary` などは、`app.css` でこれらのトークンを指している。

## テーマで変えてよいもの・変えてはいけないもの

変えてよい（テーマごとに上書きする）:

- 背景画像・背景色
- ヘッダー・サイドバー・ボタン・選択状態の色（サイドバーとスマホのヘッダーはテーマの色で塗り、PC のヘッダーはそれより薄い色にする。メインボタン・選択中のタブも同じアクセント色で揃える。エレガントのスマホのヘッダーはサイドバーと同じ夜の色）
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
- 共通のボタン部品（`components/ui/button`）の既定のボタンは、テーマの色に `--cd-theme-accent-image` を重ね、押した時は塗りを濃くして文字は白のまま。
  呼び出し側が自分の背景色（Kioku・Yoyu の `bg-os-*` など）を渡すと、グラデーションは外れる（`lib/buttonClasses.mjs`）。
- グラフ（ECharts）は CSS 変数を読めないため、`resources/js/lib/chartTheme.ts` の `CHART_COLORS` が
  読むたびに `<html>` の `--cd-theme-chart-*` を読む（テーマを変えたあとに描いたグラフは新しい色になる）。
  読めないときの予備としてスタンダードの値を持ち、`--cd-theme-chart-*` と同じ値であることをテストで確かめる。
- テーマは `<html data-cd-theme="wa">` などの属性で、同じトークンを上書きして切り替える。
  セレクタは `:root` に限らず `[data-cd-theme='…']` にする（設定のプレビューのように、要素に付けるとその中だけ別のテーマになる。
  ただし中では shadcn/ui の `--primary` などは `<html>` のテーマのままなので、`--cd-theme-*` を直接使う）。
- 下から出すシートなど、アプリの枠の外に描かれる部品でも効くよう、トークンは `:root` に置く。

## 切り替えの仕組み

| 部分 | 場所 |
|---|---|
| 選べるテーマ（値・名前・説明の正） | `app/Enums/AppTheme.php`（`standard` / `elegant` / `seasonal` / `sports` / `wa`）。季節は `ThemeSeason`（`auto` / `spring` / `summer` / `autumn` / `winter`）、競技は `ThemeSport`（`baseball` / `soccer` / `basketball`） |
| 保存先 | `users.theme`（既定 `standard`）・`users.theme_season`（既定 `auto`）・`users.theme_sport`（既定 `baseball`）。テーマを切り替えても季節・競技は残る |
| 属性に入れる値 | `App\Support\ColorThemeResolver` が決め、共有の `auth.user.colorTheme` で渡す（例: `season-winter` / `sports-soccer`。季節・スポーツ以外はテーマの値のまま）。画面側の `lib/colorTheme.mjs` の `colorThemeKey()` も同じ決め方で、保存を待たずに当てるときに使う |
| 設定画面 | 設定 > 外観（`settings/appearance`。`AppearanceController`）。テーマごとの見本（`components/settings/ThemePreview.vue`）を並べる |
| 最初の表示 | `app.blade.php` が `<html data-cd-theme="…">`（`auth.user.colorTheme`）をサーバー側で付ける（読み込み後の切り替わりで一瞬スタンダードが見えないように）。ログインしていない画面はスタンダード |
| 画面を移ったとき | `composables/useColorTheme.ts` が Inertia の `success`（サーバーから新しいページを受け取ったとき）で、共有の `auth.user.colorTheme` を当て直す。戻る・進むで復元したページの props は古いことがあるので、復元では当て直さない |
| 選んだとき | 保存を待たずに属性を書き換えてすぐ反映し、裏で保存する。保存できなければ（入力エラー・サーバーのエラー・通信の失敗）元のテーマに戻す。保存できたら先読みしたページを捨てる |

テーマを足すときは、`AppTheme` に値を足し、`clear-dawn-theme.css` に `[data-cd-theme='…']` のブロック（背景画像のトークンを含む）を足す。
季節とスポーツは共通の土台（`[data-cd-theme^='season-']` / `[data-cd-theme^='sports-']`。スタンダードと同じ）に、季節・競技ごとのブロックで背景と主な色・グラフの色を重ねる。
背景の絵はスマホ用の色が濃いので、季節は膜（`--cd-theme-bg-veil`）を 50〜58% にして文字を読みやすくする。
スタンダードで他のトークンを指しているもの（`var(--cd-theme-…)`）は、新しいテーマのブロックでも自分の値を書く
（書かないと設定のプレビューで `<html>` のテーマの値が混ざる。`tests/Unit/ThemeTokensContractTest.php` で確かめる）。
画面のコンポーネントは変えない。

## 開発の順番

1. **スタンダードを正式なデザイン基準として完成させる**（食事画面 → 今日・コンディション・実行/練習・共通のナビ）… 済み
2. テーマ切り替えの基盤（設定 > 外観。テーマのプレビューを並べ、選ぶと全画面にすぐ反映。利用者ごとに保存）… 済み
3. エレガント → 季節 → スポーツ → 和モダン の順に追加 … 済み

テーマを変えても「マトリクス」「課題管理」「実行・練習」「食事」「コンディション」の操作位置は変わらない（課題管理の画面だけは、ADR-0014 の緑系のローカルな色を使う）。
