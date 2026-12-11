# 食事記録仕様

対象フェーズ: Phase 2.5（M4b）

## 目的

その日に食べたものを記録し、カロリーと PFC（たんぱく質・脂質・炭水化物）の
日次合計・区分小計・目標達成率・推移を確認する。

## 画面

| 画面 | ルート | 概要 |
|---|---|---|
| 食事記録 | GET /meals | タブ（今日 / 推移 / 設定）+ 日付ナビ |
| マイ食品 | GET /meals/foods | ユーザー固有の食品マスタ CRUD |

サイドバーの「コンディション」は `/records` ハブへ誘導する。
ハブから食事記録（`/meals`）とコンディション管理（`/records/condition`）へ分岐する。

## 食事記録画面の構成（2026-07-18 UI 再構成）

タブで **入力（今日）と分析（推移）と設定を分離**する。空の区分カード4枚は出さない。

### 今日タブ

1. **DateNavigator** — `?date=`（既定: 当日）
2. **残り摂取ヒーロー**
   - 残り kcal（目標 − 合計。目標未設定時は設定導線）
   - 残り PFC（P/F/C）
   - 「次に摂るとよいもの」ヒント
3. **クイック操作** — いつもの食事（未実装・食品検索を開くフォールバック） / 写真（準備中） / 食品検索 / 昨日からコピー（`POST /meals/copy-previous-day`）
4. **今日の食事記録一覧** — 記録済みエントリのみ。未記録区分の空カードは出さない。`+ 食事を追加` でモーダル

### 推移タブ

- `?from=&to=`（既定: 直近 30 日）
- kcal 折れ線 / PFC 積み上げ棒（**2 軸 1 枚にしない**）
- データが無いときは空グラフではなくプレースホルダ文言

### 設定タブ

- 栄養目標（PUT /meals/goals）とマイ食品へのリンク

## エントリ追加モーダル

2 タブ構成:

| タブ | 内容 |
|---|---|
| マイ食品から | インクリメンタル検索（上限 20 件・更新日降順）。選択後に数量（サービング倍率）を入力 |
| 直接入力 | 名前 + 数量 + kcal / P / F / C を手入力。「マイ食品にも登録する」フラグ可 |

- 数量は **サービング倍率のみ**（グラム基準は v0 対象外）
- マスタ選択時の栄養値はサーバー側で「1 サービング値 × quantity」を計算してスナップショット確定
- 直接入力時は受け取った栄養値をそのままスナップショット確定

## 確定済みの設計判断

| 論点 | 決定 |
|---|---|
| 数量入力 | サービング倍率のみ。グラム基準は v0 対象外 |
| 目標設定 UI | /meals の「設定」タブ（モーダル）。今日タブは残り摂取に集中 |
| 食品初期データ | シーダーなし（空スタート）。開発用は Factory |
| 栄養素スコープ | kcal + P / F / C の 4 値のみ |
| 削除方針 | meal_entries 物理削除 / food_items soft delete |
| 外部食品 DB・バーコード・写真・点数化 | v0 対象外。実装しない |

## ルート

`/meals/foods` と `/meals/goals` を `/meals/{mealEntry}` より先に登録する。

| Method | Path | Controller | 備考 |
|---|---|---|---|
| GET | /meals | MealEntryController@index | Inertia。`?date=` `?from=` `?to=` |
| POST | /meals | MealEntryController@store | |
| PATCH | /meals/{mealEntry} | MealEntryController@update | |
| DELETE | /meals/{mealEntry} | MealEntryController@destroy | 物理削除 |
| GET | /meals/foods | FoodItemController@index | Inertia。`?query=` 時は JSON |
| POST | /meals/foods | FoodItemController@store | |
| PATCH | /meals/foods/{foodItem} | FoodItemController@update | |
| DELETE | /meals/foods/{foodItem} | FoodItemController@destroy | soft delete |
| PUT | /meals/goals | NutritionGoalController@upsert | |

## 集計・レイヤリング

| クラス | 責務 |
|---|---|
| GetDailyMealsQuery | 指定日のエントリを区分別グルーピング + 区分小計 + 日次合計 + 目標値 |
| GetNutritionChartQuery | 期間内の日別 SUM(kcal, P, F, C)。期間指定必須、全件取得禁止 |
| SearchFoodItemsQuery | user スコープ + name 部分一致 + limit 20 + 更新日降順 |
| CreateMealEntryService | スナップショット確定。`register_as_food` で food_items 同時登録 |
| UpdateMealEntryService | 同上（再計算してスナップショット更新） |
| DeleteMealEntryService | 物理削除 |
| CreateFoodItemService / UpdateFoodItemService / DeleteFoodItemService | マイ食品 CRUD（削除は soft delete） |
| UpsertNutritionGoalsService | user_id unique で upsert |

スナップショット方針は [ADR-0009](../../adr/0009-meal-records-snapshot.md) を正とする。

## バリデーション

### POST/PATCH /meals（MealEntry）

| フィールド | ルール |
|---|---|
| eaten_on | required, date |
| meal_type | required, in: breakfast,lunch,dinner,snack |
| food_item_id | nullable, ulid, 自分の food_items に存在 |
| name | required, string, max:100 |
| quantity | required, numeric, min:0.1, max:100 |
| kcal | food_item_id なし時 required。numeric, min:0, max:9999 |
| protein_g | food_item_id なし時 required。numeric, min:0, max:999 |
| fat_g | food_item_id なし時 required。numeric, min:0, max:999 |
| carb_g | food_item_id なし時 required。numeric, min:0, max:999 |
| note | nullable, string, max:500 |
| register_as_food | sometimes, boolean |

- `food_item_id` あり: クライアントの kcal/P/F/C は無視し、マスタ × quantity でサーバー計算
- `food_item_id` なし: 受け取った栄養値をそのまま確定（直接入力）
- `register_as_food=true` かつ直接入力時: food_items に 1 サービング分として同時登録

### POST/PATCH /meals/foods（FoodItem）

| フィールド | ルール |
|---|---|
| name | required, string, max:100 |
| serving_label | required, string, max:50 |
| kcal | required, numeric, min:0, max:9999 |
| protein_g | required, numeric, min:0, max:999 |
| fat_g | required, numeric, min:0, max:999 |
| carb_g | required, numeric, min:0, max:999 |

### PUT /meals/goals（NutritionGoal）

| フィールド | ルール |
|---|---|
| kcal | required, numeric, min:0, max:20000 |
| protein_g | required, numeric, min:0, max:999 |
| fat_g | required, numeric, min:0, max:999 |
| carb_g | required, numeric, min:0, max:999 |

## 認可

- 自分の食事・食品・目標のみ操作可能（Policy + `user_id` スコープ）
- 他ユーザーのデータが返らない・操作できないことを Feature テストで固定する

## 想定件数・パフォーマンス

- meal_entries: 1 日あたり数〜十数件 × 365 日/年。一覧は日付指定、推移は期間指定 + 日別 SUM
- food_items: ユーザーあたり数十〜数百件想定。検索は limit 20
- 全件取得禁止。グラフは期間必須

## 日付・タイムゾーン

- **日付の正はユーザー TZ**（`users.timezone` → `UserTimezoneResolver`。未設定時は `Asia/Tokyo`）。`GET /meals` の `?date=` / `?from=` / `?to=` 未指定時の既定はユーザー TZ のカレンダー日。
- 不正な日付クエリはバリデーションエラー（Inertia/ブラウザはリダイレクト＋エラー、JSON は 422）。

## 食事写真の方針

| 種類 | 保存 | 今日の一覧表示 | 他ユーザー |
|---|---|---|---|
| 料理・商品の外観（`food-photo-estimate/` アップロード） | `meal_entries.photo_path` に 1 枚 | する | 見えない（エントリは user スコープ） |
| 成分表 OCR | 解析後に破棄 | しない | — |
| バーコード照合 | 画像なし | しない | 栄養値だけ自分の `food_items` に残る |

料理写真は、栄養値の出典が `ai_photo_estimate` でもチェーン公式の `nutrition_db` でも保存する。判定はアップロード元のパスであり、照合ソースではない。
確定済みの `meal_entries.photo_path` は、あとから `food_items.source` が変わっても消さない。

- 写真は **その人のその食事記録** にだけ置く。`food_items` やバーコードカタログには載せない。
- 1 エントリ 1 枚まで。複数枚は保存しない（ストレージと転送の負荷を抑える）。
- 他ユーザーが同じバーコードを読んでも、自分の撮影写真は出さない。

## 昨日からコピー

- `POST /meals/copy-previous-day` は対象日に既存エントリがある場合 **拒否**（`copied: 0` + `reason: target_not_empty`）。マージ・置換はしない。
- 前日が空の場合は `copied: 0` + `reason: source_empty`。

## 「いつもの食事」

- 現状は独立機能ではなく、食品検索モーダルを開くフォールバック（未実装プレースホルダ）。専用マスタ・頻度ランキングは未実装。

## `/records` からの導線

コンディションのハブ（`/records`）の「食事記録」カードから `/meals` へ誘導する。
ハブ上部サマリに選択日の合計 kcal / PFC を出し、カード内は直近7日のミニ推移（kcal / PFC）を表示する。
当日の区分別内訳や入力 UI は `/meals` 側に寄せ、ハブでは再掲しない。

## 調べている途中の表示（2026-12-12 決定）

バーコード照会・成分表の読み取り・料理写真の推定・外食メニューの推定は、サーバーのキューのジョブで行い、画面は 1 秒ごとに結果を問い合わせる（`GET /meals/barcode-lookup/{id}`、上限 5 分）。待っている間は、スピナーだけでなく手順を出す。

| 項目 | 決まり |
|---|---|
| 段階の記録 | ジョブが進むたびに `food_lookup_requests.stage` を書く（`reading_image` 画像の読み込み / `asking_ai` AI の返事待ち / `searching_database` Open Food Facts・お店の栄養成分表の照会 / `checking` 返事の確認）。結果が出た行は書き換えない。`stage` が null のあいだは順番待ち（ジョブが始まっていない） |
| 試行回数 | `attempt` にジョブの何回目の試行かを書く。2 回目以降は、いまの手順に「再試行 N 回目」の小さな印を付ける |
| 問い合わせの応答 | `stage`・`attempt`・`queued_seconds`（順番待ちの秒数。受け付けた・撮り直して送り直したときから数える。始まったら null）を返す |
| 手順の並び | バーコード: 受付 → 商品データベース。成分表: 受付 → 写真の読み込み → AI → 確認。料理写真: 受付 → 写真の読み込み → AI → 確認 →（店名が分かってその段階になったときだけ行を足す）お店の栄養成分表。外食メニュー: 受付 → お店の栄養成分表 → AI → 確認。済んだ手順は「〜ました」、いまは「〜ています」、これからは短い名前で出す |
| 見た目（2026-12-12 案 A に決定） | 見出しは 1 つ（ダイアログの見出しは読み上げ用に残して画面上は隠す）。送った写真があれば小さな画像を添え、下にいまの手順を 1 行。進み具合のバー（いま / 全体）と経過時間、その下に手順の一覧 |
| 処理が始まらないとき | 順番待ちが 20 秒を超えたら「まだ始まっていません。混み合っているか、止まっている可能性があります。」と出し、「このまま待つ」（知らせを閉じる）と「手入力で登録」（照会を手放して手入力の画面へ。バーコード・成分表はマイ食品の手入力、外食・料理写真は食事画面の手入力）を選べるようにする。キューのワーカーが動いていないときに、5 分待たせ続けないため |
| 撮り直し | 成分表を撮り直して送ったら、段階と試行回数を空に戻し、順番待ちから表示し直す |
