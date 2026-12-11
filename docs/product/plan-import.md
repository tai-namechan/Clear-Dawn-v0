# 計画の取り込み（2026-12-11 決定）

製品方針（2026-12-08 議事録「2. 個人の計画を、所定形式のファイルから取り込む」）を実装するための仕様。
単語学習・バイオリン復帰計画・トレーニングメニューなどを、コードに固定せず、利用者ごとのデータとして取り込む。

想定する流れ: ChatGPT / Claude に希望を伝える → アプリが受け付ける形式で出力してもらう → ファイルを取り込む。

## 形式: JSON（版番号つき）

議事録では CSV が候補だったが、**JSON にする**。

| 確かめたこと | CSV | JSON |
|---|---|---|
| 親子関係（プログラム → フェーズ → 週、DAY → STEP → 種目） | 1 枚の表では表せない。複数ファイルか、行ごとに親の番号を持たせる必要がある | 入れ子でそのまま表せる |
| 曜日・セット数・回数・重量・テンポ | 列で表せる | 項目名つきで表せる |
| 週ごとに変わる指示（W1〜W11 の重量、今週の CUE） | 週 × 種目の別表が要る | 配列で表せる |
| ChatGPT / Claude の出力 | 列のずれ・カンマを含む文の扱いで崩れやすい | 形が決まっていれば安定して出せる。検証もしやすい |
| 人が手で直す | 表計算ソフトで直せる | テキストエディタで直す（取り込み前のプレビューで中身を確かめる） |

今の Program の構造（docs/product/screens/programs.md）は入れ子が深く、週別処方も持つため、CSV では表しきれない。
単純な一覧（1 つのルーティンの種目だけ、など）を CSV で取り込む形は、必要になったら別に足す。

- 文字コードは UTF-8。拡張子は `.json`。貼り付けでも受け付ける。
- 先頭に `"format": "clear-dawn-plan"` と `"version": 1` を必ず書く。形式を変えるときは `version` を上げ、古い版も読めるようにする。
- 下の例は、このページの検証をすべて満たす（AI に渡す説明文にもこの例を使う。5-2 で、この例がそのまま取り込めることをテストで確かめる）。

## ファイルの形

```json
{
  "format": "clear-dawn-plan",
  "version": 1,
  "program": {
    "name": "ヴァイオリン復帰（例・2週）",
    "purpose": "10/1 のレッスン復帰までに、音・弓・譜読みを作り直す",
    "design_philosophy": "上げるのは原則 1 軸"
  },
  "schedule": { "starts_on": "2026-07-27", "ends_on": "2026-08-09" },
  "items": [
    { "key": "scale", "name": "音階", "category": "music", "tracking": "duration" }
  ],
  "phases": [
    { "name": "再接触", "intent": "base", "weeks": [1, 2], "progression_conditions": "開放弦が毎日続く" }
  ],
  "weeks": [
    { "number": 1, "intent": "毎日触る" },
    { "number": 2, "intent": "音を揃える" }
  ],
  "days": [
    {
      "code": "A",
      "name": "音・基礎＋カノン",
      "assignment": "weekday_fixed",
      "weekday": 1,
      "priority": "keep",
      "minutes": [30, 45],
      "steps": [
        {
          "name": "音階",
          "kind": "technique",
          "required": "required",
          "minutes": 10,
          "items": [
            { "ref": "scale-a", "item": "scale", "sets": 2, "amount": { "value": 5, "unit": "min" }, "cues": "弓を最後まで" }
          ]
        }
      ]
    }
  ],
  "week_prescriptions": [
    { "week": 1, "ref": "scale-a", "fixed_load": 60, "load_unit": "bpm", "intent": "G dur", "note": "♩=60" },
    { "week": 2, "ref": "scale-a", "fixed_load": 66, "load_unit": "bpm", "intent": "G dur", "note": "♩=66" }
  ],
  "constraints": [
    { "key": "V1", "description": "痛みが出たらその日は弾かない" }
  ]
}
```

### 項目

| 場所 | 項目 | 必須 | 内容 |
|---|---|---|---|
| `program` | `name` | ○ | プログラム名（利用者の中で重複の判定に使う） |
| | `purpose` / `design_philosophy` | | 目的・考え方 |
| `schedule` | `starts_on` / `ends_on` | ○ | 期間（`YYYY-MM-DD`）。週 n の開始日は `starts_on` + 7×(n−1) 日 |
| `items[]` | `key` | ○ | ファイルの中だけで使う種目の名前（英数字と `-`） |
| | `name` | ○ | 種目名。利用者の既存の種目と名前が同じなら、それを使う（新しく作らない） |
| | `category` | ○ | `strength` / `baseball` / `mobility` / `care` / `music` / `study` / `life` / `other` |
| | `tracking` | ○ | 記録の仕方 `weight_reps` / `reps` / `duration` / `distance` / `check` / `count` / `text` |
| `phases[]` | `name` / `intent` / `weeks` | ○ | フェーズ名・意図（`base` / `deload` / `intensify` / `taper` / `test`）・含む週番号 |
| `weeks[]` | `number` | ○ | 1 から順に。`intent` は任意 |
| `days[]` | `code` / `name` | ○ | DAY の記号と名前。`code` はファイルの中で一意 |
| | `assignment` | ○ | `weekday_fixed`（曜日固定）/ `sequential`（順番制）/ `fallback`（手動で差し替える短縮版） |
| | `weekday` | 曜日固定なら○ | 1=月 … 7=日 |
| | `priority` | | `never_cut` / `keep` / `cut_ok`（既定 `keep`） |
| | `minutes` / `optional` / `note` | | 所要時間の幅・任意の日・メモ |
| | `choice` | | その日に 1 つ選ぶ選択肢（例: 水曜 = 上半身補助 / ヨガ / ロードワーク / 完全休養）。`{ "name", "hint", "options": [{ "key", "label", "description", "minutes" }] }` |
| `days[].steps[]` | `name` / `kind` | ○ | STEP 名と種類（`preparation` / `movement` / `power` / `throwing` / `strength` / `accessory` / `arm_care` / `conditioning` / `cooldown` / `technique` / `reading` / `repertoire` / `review`） |
| | `required` | | `required` / `recommended` / `skippable`（既定 `required`） |
| | `minutes` / `purpose` / `note` | | |
| | `start_condition` / `completion_condition` / `abort_condition` | | 始める・終える・中止する条件（例: しびれが出たら即中止） |
| | `option` | | `choice.options[].key` を指す。その選択肢を選んだときだけ行う STEP |
| `steps[].items[]` | `item` | ○ | `items[].key` を指す |
| | `ref` | 週別処方を載せるなら○ | 週別処方から指すための名前。ファイルの中で一意 |
| | `sets` / `reps` / `amount` / `load` / `percent_of_reference` / `reference_lift` / `rpe` / `rest_seconds` / `side` / `tempo` / `cues` / `note` | | 処方。`percent_of_reference` は基準リフトの 1RM に対する比（個人の 1RM はファイルに書かない） |
| | `required` / `progression` / `alternates` / `completion_condition` / `abort_condition` | | 必須度・進め方（`fixed` / `weekly` / `percent`）・代替種目・終える条件・中止する条件 |
| `week_prescriptions[]` | `week` / `ref` | ○ | どの週の、どの種目か |
| | `fixed_load` / `load_unit` / `percent_of_reference` / `sets` / `reps` / `rpe` / `is_test` / `intent` / `note` | | その週だけ変わる指示（docs/product/screens/programs.md「週別処方 → ルーティンステップの反映」）。`load_unit` は種目ごとに 1 つ（最初に書かれた単位を、種目の処方に持つ） |
| `constraints[]` | `key` / `description` | ○ | 配置原則・上限・安全ルールなど |
| | `kind` / `params` | | 種類（既定 `program_rule`）と、上限の数値などの補足（オブジェクト） |

## 検証

取り込む前に全部を検証し、1 つでも問題があれば何も登録しない。エラーは「どこの・何が」を日本語で返す（例: `days[2].steps[0].items[1].item: "scal" という種目は items にありません`）。

- `format` と `version` が読める組み合わせか
- 必須項目・値の種類（日付・整数・決まった値）
- 参照: `steps[].items[].item` が `items[].key` にある／`week_prescriptions[].ref` が `ref` にある／`week` が `weeks` の範囲内／`phases[].weeks` が重ならず全週を覆う／`steps[].option` がその DAY の `choice.options[].key` にある
- 期間: `starts_on` ≤ `ends_on`、週の数が期間に収まる
- 曜日固定の DAY に `weekday` がある
- 一意: `items[].key`・`days[].code`・`ref`・`choice.options[].key`・`constraints[].key`。大文字小文字だけが違うもの（`Scale` と `scale`）も重複として扱う（DB の照合順序によって同じ値になるため）
- `items[].name` もファイルの中で重複させない（前後の空白・全角半角・大文字小文字の違いを無視して比べる）。同じ種目を 2 つの key で書くと、どちらを使うか決められないため
- 単位: 同じ `ref` の重量の単位（`load.unit` と週別処方の `load_unit`）は 1 つにそろえる。`kg` と `bpm` のように混ぜたファイルは止める（週別処方の行には単位を持てず、2 週目以降の単位が失われるため）。単位は空にしない
- 小数の桁: 量・重量は小数 2 桁まで、`percent_of_reference` は 4 桁まで、`rpe` は 1 桁まで（DB の列に入る桁。丸めて保存しない）
- 知らない項目（この表にない項目。例: `program.goal`）は登録を止めないが、保存されない。プレビューに 1 行で場所を添える
- 大きさの上限: ファイル 1MB、52 週、DAY 30、1 DAY の STEP 40、1 STEP の種目 30、週別処方 3,000
- 文字数と数値は DB の列に入る範囲まで（短い文字の項目は 255 文字、長い文章は 2000 文字、量・重量は 0〜999999.99）
- それでも登録中に DB のエラーが起きたときは、トランザクションで全部取り消し、「何も登録していません」と画面で伝える（下書きは残す）
- 個人を特定できる情報や先生の言葉の原文は入れない（docs/product/screens/programs.md の方針。ファイルの説明に書いて伝える。中身からは判定しない）

## 重複・更新か追加か

- 種目（実施項目）: 利用者には聞かない（実施項目は普段の画面に出ない内部の項目のため。docs/product/screens/routines.md）。
  名前（前後の空白・全角半角・大文字小文字の違いは無視）に加えて、分類（`category`）と記録の仕方（`tracking`）も同じで使用中の実施項目があればそれを使い、なければ作る。
  名前だけでは結びつけない（例: 時間で記録する「音階」に、回数の指示を付けない）。条件に合う項目が複数あれば、いちばん古いものを使う。
- プログラム: 利用者の中で同じ名前のプログラムがあるとき、プレビューで選んでもらう。
  - **新しい版として取り込む**（既定）: 既存のプログラムに新しい版を作り、有効にする（版改訂 C と同じコピーオンライト）。
    旧版と、実行済みの記録・プランは残す。
  - **別のプログラムとして追加**: 名前に「（2）」などを付けて新しく作る。付けた結果が 255 文字を超えるときは、元の名前の末尾を削って収める。付く名前はプレビューに出す。
- プログラム名の一致も、種目と同じく前後の空白・全角半角・大文字小文字の違いを無視して比べる（DB の照合順序に任せない）。
- 同じ名前がなければ、新しいプログラムとして作る。
- 実行済みの記録を書き換える取り込みはない（docs/product/screens/programs.md 設計原則 1）。

## 二重登録とプレビューのあとの変化（Stage 1B・2026-12-11 決定）

利用者に新しい判断は求めず、裏側で次のように扱う（docs/audit/2026-12-11-plan-import-pr-review.md R04・R05）。

- **登録先の固定**: プレビューの画面に、その画面が見せている登録先（同じ名前のプログラムとその有効な版、別のプログラムとして足すときの名前、既存の実施項目との結びつき）の指紋を渡し、「登録する」で送り返してもらう（同じプレビューを 2 つのタブで開いていても、押した画面が見ていた登録先で比べる）。登録するときに今の登録先と比べ、違っていれば（名前が変わった・消えた・同じ名前が増えた・版が改訂された・使える実施項目が増えた／消えた）何も登録せず、今の中身でプレビューを表示し直して「確かめてからもう一度押してください」と伝える。
- **同じ下書きの登録は 1 回だけ**: 登録した結果を `plan_import_receipts`（利用者・下書きの token・登録方法・プログラム・版）に残す（利用者と token の組は一意）。二重クリックや通信が切れたあとのやり直しで同じ下書きをもう一度送っても、新しく作らずに最初の結果（ロードマップ）を開く。別の登録方法（新しい版／別のプログラム）で送り直したときは、作らずに「すでに〇〇として取り込んであります」と伝える。
- **同時の登録**: 登録の処理は利用者ごとに 1 つずつ行う（利用者の行をロックする）。版番号や「（2）」付きの名前がぶつからない。
- 同じファイルを読み込み直す（新しい下書き）と、別の登録として扱う（意図して 2 つ目を作る操作）。
- 記録（receipt）は登録 1 回につき 1 行。消す期限は決めていない。

## 画面の流れ

1. **取り込み**（実行・練習 > プログラム > 「ファイルから取り込む」）: ファイルを選ぶか、JSON を貼り付ける。
   この画面に、ChatGPT / Claude へ渡す説明文（この形式の説明と例）をコピーできるボタンを置く。
2. **プレビュー**: プログラム名・期間・週の数・フェーズ・曜日ごとの DAY・新しく作る種目と既存を使う種目の数・同名プログラムの有無（版にするか追加するか）を見せる。
   知らない項目があれば、保存されないことを 1 行で添える（登録は止めない）。
   検証エラーがあれば、ここで一覧にして登録させない。エラーの場所は「DAY 1 › STEP 2 › 種目 1 の amount.value」のように言葉で出し、
   計画を作った AI に貼って直してもらう文をコピーできるようにする。
3. **登録**: 確認したら 1 つのトランザクションで登録し、ロードマップへ移す。
   プレビューで読んだ中身は、登録まで利用者ごとに 30 分だけ保存する（同じファイルをもう一度送らせない）。

当日のプランは、今までどおりプログラムから生成される（生成を画面の表示から切り離すのは 5-4）。

## 実装（5-2）

| 部分 | 場所 |
|---|---|
| 入口 | 実行・練習 > プログラム > 「ファイルから取り込む」（`/programs/import`） |
| 例 | `resources/plan-import/example.json`（このページの例と同じであることをテストで確かめる。AI への説明文にもそのまま入る） |
| 検証 | `App\Services\PlanImport\PlanImportValidator`（エラーは 1 回に 50 件まで） |
| プレビュー | `PlanImportPreview`（要約）・`PlanImportDrafts`（読んだ中身を利用者ごとに 30 分保存） |
| 種目の結びつけ | `PlanImportItemMatcher`（分類・記録の仕方まで同じ実施項目だけ使う）。名前の照合と「（2）」付けは `PlanImportNames` |
| 画面の説明 | `resources/js/lib/planImportGuidance.mjs`（エラーの場所の言い換え・AI に直してもらう文） |
| 登録 | `ImportPlanService`（1 つのトランザクション。利用者の行のロック・登録先の比較・`plan_import_receipts` への記録もこの中） |

## 進め方（計画の F）

| 番号 | 内容 |
|---|---|
| 5-1 | この仕様 |
| 5-2 | 汎用の取り込み（検証・プレビュー → 確認 → 登録）… 済み |
| 5-3 | バイオリン・11 週の計画を、この形式のデータファイルに移す。コマンド（`cleardawn:install-program` / `install-violin-program`）はデータファイルを取り込む形にする。登録済みの利用者のプログラムと実績の ID はそのまま（入れ直さない） |
| 5-4 | 当日のプラン生成を、画面の表示（GET）から切り離す |

## 決めていないこと

- 取り込んだ計画を書き出す（今の計画を JSON で取り出して、AI に直してもらう）か。
- 単純な一覧の CSV を受け付けるか。
