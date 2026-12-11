# PR #242・#243 追加レビュー（2026-12-11）

状態：調査結果。パッチ作成・マージなし。

基準：[main](https://github.com/tai-namechan/Clear-Dawn-v0/tree/cf35cac3be9aa1cbde35ea0221f9ee441f24b512)、[#242 head](https://github.com/tai-namechan/Clear-Dawn-v0/tree/2fbc8d871833814bd452b3b55a8c899017d6e49e)（16ファイル、+2504/-6）、[#243 head](https://github.com/tai-namechan/Clear-Dawn-v0/tree/ce35f3c561f3e4a199ce17380d287a91336ba535)（2ファイル、+22）。両 PR は調査時 open、未マージ。以下のコード位置はこの固定版。高＝計画・実績の意味や登録単位を壊す可能性、中＝入力の欠落・制約・再現性、低＝表示等の補足。静的に確認した経路と未実証の実行結果を区別する。

## 1. #242 でできていること

- V1 仕様の JSON をアップロードまたは貼り付け、UTF-8/深さ/型/Enum、週・DAY・選択肢・種目 ref・週別処方の整合を確認する。プレビューにエラーと要約を表示する。
- `ProgramImportController` と PreviewPlanImportRequest/StorePlanImportRequest、4つの PlanImport Service に責務を分けている。登録はユーザー確認後、version / new の選択で処理。
- ImportPlanService::handle（41行付近）で種目作成、Program 更新/新規、旧 active 版 superseded、版・フェーズ・週・DAY・手順・処方・制約を一つの DB::transaction に含める。DB の同一接続で例外が外へ伝播する限り、これらは rollback 対象。キャッシュ下書きの read/forget やレスポンスはトランザクションの外であり、DB登録と一体ではない。
- PlanImportDrafts は user ID を含む token キー、30分 TTL。成功後 forget する。別ユーザーへの漏洩の回帰テストがある。
- ProgramImportTest は新規作成、BPM保存、名前照合、改版、別名登録、構造不正のゼロ書込、他ユーザー token・期限切れを含む。PlanImportValidatorTest は参照・重複・各種構造等を検証する。実際の PHP 実行は今回未確認。

## 2. 指摘一覧

| ID | 重要度 | 判定 | 問題・確認根拠 | 影響 / 推奨 |
|---|---|---|---|---|
| R01 | 高 | 経路確認 | main 由来の GetProgramRoadmapQuery（約76–92行）は percent × 現在1RM の display_load を返すが fixed_load を返さない。Roadmap.vue（約161–235行）は重量・1RM比・sets×repsを主に描画。intent/note を受け取っても処方行に表示しない | V1例の固定BPM 60→66 が週のロードマップから分からない。固定値/相対値/時間/回数/文章を区別して表示（下記） |
| R02 | 高 | 経路確認 | ImportPlanService::matchExistingItems（99–117行）で所有者内の全種目を正規化名で keyBy。category, tracking_type, is_active, 標準単位との照合なし。複数同名も1件に潰れる | 音階 duration に reps の指示を結びつける。候補全件と不一致を提示し、選択なしで保存しない |
| R03 | 高 | 経路確認 | 同 service::createWeekPrescriptions（308–334行）、最初の非null load_unit を base の null にだけ入れ、残りの単位は保存しない。週別行に単位なし。Validator::validateWeekPrescriptions も ref ごとの単位整合を検証しない | W1 kg、W2 bpm 等でW2の数値を誤単位表示/実行。V1はrefごと同一次元・単位を要求するか明示的な変換。黙って採用禁止 |
| R04 | 高 | 経路確認 | PlanImportPreview::summarize は既存候補を毎回読む。Drafts は JSON と errors のみ。Store は token/mode を受け取り、ImportPlanService::handle で名前・種目を再検索し version モードでも対象不在なら新規 | プレビューと登録間の rename/別版/有効化/削除/新規同名で対象が変わる。対象 ID と revision（関連集合含む）・解決内容を固定。stale は409相当で再プレビュー |
| R05 | 高 | リスク確認、並行再現未実施 | token get → DB transaction → cache forget。DBに取り込み要求uniqueなし。Programの名前・RoutineItemの名前はuniqueではない。版番号は max+1 と unique(program_id,version_number)。同じファイルの新tokenは別の登録 | 二重クリックやレスポンス喪失で別プログラム・同名種目、改版競合（uniqueエラーまたは連続版）。DBの要求ID＋結果記録・対象ロック。同内容を意図的に再登録する場合と retry を区別 |
| R06 | 中 | 経路確認、DB結果未実測 | Validator::validateProgram name max255、ImportPlanService::uniqueName（159–167行）で suffix を無制限に追加。DB name string255 | 255文字+（2）で上限越え。候補をプレビューに固定し suffix 含めて長さを確保。Unicode境界/10・100件目等を試す。表示名はIDでない |
| R07 | 中 | 経路確認 | Validator::validate（63–87行）等が既知キーを選んで検査し、未知キーのパス列挙がない。保存も既知項目抽出 | goal/status 等のAI出力を黙って落とす。V1互換の警告と使用者確認、新版はstrict未知項目検査。実際に意味を支える項目を追加するか明示的な非対応 |
| R08 | 中 | テスト不足 | DB::transaction による一括性は確認。ProgramImportTest 約137–159行は「検証で失敗、書込開始なし」。書込途中の例外、旧版状態を戻す検証はない | 作成中に失敗を注入して種目、Program、旧active、子行、receipt全ての rollback を検証する |
| R09 | 高 | 経路確認、実データ未確認 | ImportPlanService::handle は版を superseded にするだけ。GenerateProgramDayPlansService（72–74行）と unique が同一版内のみ、GetTodayQuery（20–21行）は版/archivedを絞らない | 旧版から作った未来の ready Plan と新版 Plan が同日に並ぶ。既存セッション/手動調整を保護し版横断の実行枠と有効日を決める |
| R10 | 中 | 経路確認、DB結果未実測 | validatePrescription（491–540行）amount/load は数値と単位文字列長のみ、負値・桁数/精度・空単位・trackingとの不一致を十分に制限しない。decimal(8,2) 等のDB定義、整数列、分数範囲を照合。週固定値0–100000だが小数精度の保証なし | 受理後にDBエラー/丸め/負値。有限性、範囲、精度、unit allowlist、unsigned上限をFormRequest/Domainで照合し、エラーパスを返す |
| R11 | 中 | 一部保証あり | ProgramImportTest 約179–198行の旧版保持は旧versionとDAY等の保持を確認。Session/BlockLogを作成したケースは未検証 | 過去の実績・版・ユーザー編集を維持することを独立して検証。SessionResource の live tracking参照も下記 |
| R12 | 中 | 経路確認 | 同一ファイル内に異なる key の正規化同名がある場合、ensureRoutineItems の既存mapは新規作成前に取得。重複候補を後続keyで自動結合しない | マスタが増殖、意図が曖昧。同名同互換も明示的な共有/別作成をプレビューに出す |
| R13 | 中 | 経路確認 | GenerateProgramDayPlansService::resolveTargets（308–347行）が週のfixed/percentをそれぞれbaseへfallbackし、固定値を優先。base amountがrepsより優先 | base固定→週percentの指定やbase amount→週reps変更が想定と違う可能性。子の処方を独立した数値の寄せ集めでなく種別ごとのoverrideとして定義 |
| R14 | 中 | 要実測 | 名前照合はPHP正規化、Program名とDB uniqueはDB照合順序に依存。Validatorの文字列 key/ref 比較、DBのcase sensitivity・キーの扱いが同じとは限らない | 大文字小文字・全半角・数字のみの key のケースを検証。実行DB/照合順序未確認。成功しても曖昧な名前は自動選択しない |

R01 と R09 は #242 が新しく導入したという意味ではなく、既存のプログラム基盤の問題が汎用取り込みで表面化するもの。R02～R08 等は #242 の追加経路。指摘には再現例・根拠があるが、本番で事故が発生したとの主張ではない。

## 3. ロードマップと処方の汎用設計（提案）

例：音階を 2セット×5分、W1固定60 bpm、W2固定66 bpm、intent「G dur」、note「弓を最後まで」。V1例はこれに近いデータを保存するが、Roadmap は筋トレの割合・重量中心で不十分。Program詳細の base fixed_load と週画面の値も同一表現ではない。

| 計測方式 | 基本表示 | 週ごとの上書きの例 |
|---|---|---|
| weight_reps | 3×8回、40 kg または基準値の70%（暫定換算） | 重量・セット・回数・RPE |
| reps | 2×12回、必要時に補助負荷 | 回数・セット |
| duration | 10分、2セット×5分、任意のBPM | 時間（V1で週ごとのamountは表せない）、BPM |
| distance | 400 m × 4、任意のペース | 距離（V1の週別amountは非対応） |
| count | 200語、20問 | 数＋単位（V1の週別amountは非対応） |
| check | 実施チェック、完了条件 | 指示・実施有無 |
| text | 読譜・音質・技術理解など文字指示 | 練習intent・note・条件 |

すべてで intent / note / cues / optional required / abort 条件を必要に応じて表示。セットまたは回数の一方が未指定でも、分かっている値だけ表示。基準なしの相対値は「基準未登録」であり0 kgではない。基準値・適用日・単位を明示、過去 Plan の表現は生成時値。kgとlbは同次元の明示変換が可能でも、kgとBPMの変換は不能。

提案コンポーネント：PHP側の `PrescriptionResolver`（型付き、週/基本と適用日を指定、丸め・単位・override規則を一元化）を RoadmapQuery と生成Serviceが使う。Vue `PrescriptionSummary`（既存の表示部品を調べて必要な差分のみ）では受け取った意味と単位を描画する。体力系の1RM換算を音楽/学習に流用しない。V1 の既存生成規則を突然変えず、不整合検出と互換テストの後、V2 の明示種別で採用する。Roadmapは現行で週別行が存在する処方しか列挙しない（基本処方だけの種目も含めた対象日の解決結果を表示する必要がある）。版指定による旧ロードマップ参照も提案であり、現行Queryはactive版を選ぶ。旧実績のスナップショットは書き換えない。

種目の照合は stable ID → owner・有効状態・カテゴリ・tracking・単位の互換確認 → 同名候補一覧。IDのないV1は候補提示。唯一の完全互換候補のみ「再利用候補」とし、選択確定は保存前。非互換/無効/複数は「別種目として登録」「既存を選びファイル処方を修正して再検証」「取り消し」。既存マスタのtrackingを裏で変えない。無効を使う場合の再有効化は別の明示操作。例：音階（duration）と音階（reps）なら自動再利用なし。

## 4. #243 追加レビュー

差分は resources/css/clear-dawn-hero.css と tests/JavaScript/clearDawnHeroDesign.test.mjs。前者で `.cd-clear-app > .h-full { min-height: min-content; }` を追加。下部ナビのための既存 bottom padding（4.5rem + safe-area）と、スクロールコンテナの高さ・コンテンツの最小高さを整合させる狙い。ルール自体はモバイル media query の外、直属 h-full 要素が対象である。PCへの影響や対象外DOMを実測なしで断定できない。JSテストはCSSのパターンを検査しており、実際のスクロール高さ・タップ可否を保証しない。

| 確認 | 判定 |
|---|---|
| CSS変更範囲 | 2ファイルのみ。DB/機能状態への変更なし |
| 静的テスト | #243 の対象20件すべて成功（hero / navigation 合計） |
| 実機・ブラウザ | 未実施。PR記載の測定を独立再現していない |
| 追加受入 | 320/390/430px + PC、短/長いページ、下部固定ボタン、入力キーボード・safe-area、縦横回転、既存 nested scroll、Capacitor、h-fullを持たない画面、タブ切り替え時のスクロール復元を確認 |

## 5. テスト証跡と追加受入条件

実施：Node 24.22.3、#242 で `node --test tests/JavaScript/planImport.test.mjs tests/JavaScript/planProgress.test.mjs tests/JavaScript/todayPlanDisplay.test.mjs` → 9/9。#243 で hero/navigation → 20/20。main全件 → 246成功、1テストファイル失敗（clsx依存未導入）。PHP CLI がないため Feature/Unit はソース確認のみ。並行性テストは本番同等DBで別接続を用意し実施すべき。GitHub commit combined status 取得では両headとも statuses が空だった（Actions check runsの成功を確認できる結果ではない）。CI成功を今回の実測と混同しない。

| ケース | 期待する確認 |
|---|---|
| 書込後の例外（新版作成後、週別処方作成途中） | 新規の全子行/マスタ/receiptなし、旧active版・purposeが元通り |
| 255文字名、10回目suffix、多バイト | 上限以内、プレビュー名と保存名が一致 |
| 名前一致、異カテゴリ/計測、無効、複数、同ファイル同名 | 全候補提示、無断再利用なし、選択と再検証 |
| 基本kg/週bpm、週単位の順序逆転、桁超過/NaN相当/空単位 | 該当パスで拒否、登録ゼロ。互換単位の変換は明示 |
| preview後に他画面で更新・削除・新規同名、版追加 | stale、結果を勝手に変えない |
| 同request並行、通信切断→再送（別token含む）、異request同内容 | 同一要求は1結果。別要求同内容は警告・意図的複製のみ許可 |
| 未知root/入れ子キー | V1警告と確認、V2拒否、拡張許可範囲明示 |
| W1/W2 fixed BPM、固定kg、1RM未設定、セットなし、intent/note | 週表示と実行Planの意味が一致、0表示やkg誤表示なし |
| 改版前後、未来のready/手動調整/開始済/過去完了 | 日付単位の既存枠を維持または明示的に置換、実績/旧版が同一 |
| #243 UI | 上記 viewport/端末マトリクスで最下部の操作が可能 |

結論：トランザクションを外すのではなく活かし、課題管理の共通取り込みに拡張する前に R02–R05/R09 の意味・競合の境界を決める。R01は音楽/学習で利用する上で同等に優先する。今回 PR の承認・マージは行っていない。

## 6. 追記：main への反映状況（2026-12-11）

上の指摘は #242 の途中版（2fbc8d8）が対象。#242 はその後の修正を含めて main に squash マージされた（a2c4da9）。#243 もマージ済み（78c9baf）。その後の対応状況は次のとおり（Stage 1A の PR を含む）。

| ID | main での状態 |
|---|---|
| R01 | 対応（Stage 1A/1C）。ロードマップは DAY ごとに全種目を並べ、当日のプラン生成と同じ `ProgramPrescriptionResolver` で週ごとに解決した値を出す。固定値はその単位（bpm 等）、1RM 未登録は「1RM比 n%（1RM未登録）」、量はわかっている値だけ |
| R02 | 対応。名前だけでは結びつけず、分類・記録の仕方まで同じで使用中の実施項目だけを使う（なければ作る）。利用者には聞かない（実施項目は普段の画面に出ないため、利用者の判断で 2026-12-11 に選択画面をやめた） |
| R03 | 対応。同じ ref の単位（基本と週別）が混ざるファイルは止める。空の単位も止める |
| R06 | 対応。「（n）」を付けても 255 文字に収め、付く名前をプレビューに出す |
| R07 | 対応（V1 は警告のみ）。知らない項目は登録を止めず、保存されない場所をプレビューに 1 行で出す（確認のチェックは、利用者の判断でやめた） |
| R08 | 対応。旧版を superseded にした後（週別処方の作成中）の失敗で、全テーブルの行数・旧版の状態・目的が元どおりになることをテストで確認 |
| R10 | 一部対応。範囲・負値・小数の桁（量・重量 2 桁、比 4 桁、RPE 1 桁）・空の単位を止める。単位の allowlist は設けない（bpm・分・ページなど領域ごとに自由な単位を使うため。混在は R03 で止める） |
| R12 | 対応。ファイルの中で同じ名前（空白・全角半角・大文字小文字を無視）の種目は止める |
| R14 | 対応。key・code・ref・選択肢・ルールの key は大文字小文字だけの違いも重複として止める。プログラム名・種目名の照合は PHP で行い、DB の照合順序に任せない |
| R04 | 対応（Stage 1B）。プレビューの画面が見せている登録先（同じ名前のプログラム・有効な版・「（2）」の名前・実施項目の結びつき）の指紋を画面から送り返してもらい、登録時に比べる。違えば何も登録せず、今の中身で表示し直す |
| R05 | 対応（Stage 1B）。登録の結果を `plan_import_receipts`（利用者・token で一意）に残し、同じ下書きのやり直しでは最初の結果を開く。別の登録方法での送り直しは止める。登録は利用者の行をロックして 1 つずつ行う。別の接続を使った実際の同時実行の試験（本番と同じ MySQL）は未実施 |
| R09、R11、R13 | 未対応（Stage 2。R13 の生成規則は変えず、ロードマップも同じ規則で表示する） |
