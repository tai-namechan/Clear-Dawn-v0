# 素材（アセット）管理ルール

UI 仕様書 v2「画像・素材仕様」を移植したもの。

## 役割分担

| 区分 | 内容 |
|---|---|
| AI に作らせるもの | 大理石背景、月、星、バイオリン線画、装飾ライン |
| 自分で調整するもの | 色味、透明度、サイズ、配置、SVG 化、余白削除、ファイル名、ディレクトリ管理、WebP 変換 |
| 自分で設計するもの | ロゴ、UI パーツ、ボタン、テーブル、サイドバー構造、デザイントークン、レスポンシブ、状態管理 |

## ディレクトリ構成

```text
public/images/
    backgrounds/
        paper-marble-mist.png
        themes/
            cd-theme-{name}-{pc|sp}.webp
    decorations/
        moon-glow.png
        stars-soft.png
        title-ornament.svg
        sidebar-violin.svg
    logo/
        clear-dawn-mark.svg
        clear-dawn-wordmark.svg
        clear-dawn-logo.svg
    icons/
        nav-dashboard.svg
        nav-memo.svg
        nav-review.svg
        nav-settings.svg
        nav-goals.svg
        nav-habits.svg
```

M0 で配置済みの素材は上記 `backgrounds/` と `decorations/` 配下の 5 ファイル。
`logo/` と `icons/` は未配置（命名・配置方針の参照用）。

- ナビアイコンは原則 `@lucide/vue` コンポーネントを使用する。
  `icons/` 配下の SVG ファイルは Lucide にない独自アイコンが必要になった場合のみ追加する

### テーマ背景（WebP）

`public/images/backgrounds/themes/` に、テーマごとの全面背景を置く。UI の後ろ（全画面の最背面）に敷く前提の素材。

- `-pc`: 横長 1920×1080、`-sp`: 縦長 1080×1920。幅 768px 未満は SP、以上は PC を使う（`cd-wa-*` と同じ切り替え基準）
- PNG の原本はリポジトリに入れない（WebP のみ）

| `{name}` | 内容 |
|---|---|
| `standard` | スタンダード（白・淡い青） |
| `elegant-marble` | エレガント（白大理石） |
| `season-spring` / `season-summer` / `season-autumn` / `season-winter` | 季節（桜・青葉・紅葉・雪） |
| `sports-baseball` / `sports-soccer` / `sports-basketball` | スポーツ |
| `japanese-modern` | 和モダン |

- `background-size: cover; background-position: center;` で敷き、単色のフォールバック色を指定する
- カードは不透明な白系のままにし、本文を絵柄の上に直接載せない。情報量の多い画面では 20〜45% の白オーバーレイを重ねてよい
- テーマで変えるのはアクセント色まで。状態色（警告・ステータス・PFC など）は上書きしない

## ルール

- ビットマップ画像（背景等）は WebP 変換版を用意し、実装では WebP を優先する
- 装飾ライン・サイドバー装飾（バイオリン）は SVG で管理し、`currentColor` / CSS 変数 / `mask-image` で着色できる形にする
- 月・星は M0 では半透明 PNG（`moon-glow.png` / `stars-soft.png`）で配置する
- ファイル名は kebab-case、内容が分かる命名にする
- 画像にしてよいのは「世界観素材」のみ。UI（サイドバー全体・テーブル・ボタン・カード・
  モーダル・文字入り UI）は画像化しない（[design-system.md](./design-system.md) 11. 参照）
- 素材はライセンス上問題のないもの（自作 / AI 生成 / 商用利用可）のみ使用する

### 機能の選択の縮小画像（スマホ・WebP）

`public/images/onboarding/feature-{today|meals|condition|practice}.webp`。初回の機能の選択画面（docs/product/feature-selection.md）で使う。

- スタンダードのテーマ・スマホ幅 390px・2 倍で、見本のデータ（食事・目標・コンディション 7 日分・当日のプランと完了したセッション・マトリクスの項目）を入れた各画面を撮る
- グラフ・PFC の棒・進み具合の輪に、データと色が出ている状態にする。下部ナビは隠して撮る
- 各画面の代表的な部分を 390×488（4:5）で切り出し、横 400px の WebP（品質 82 前後）にする
- 画面の見た目が大きく変わったら撮り直す

