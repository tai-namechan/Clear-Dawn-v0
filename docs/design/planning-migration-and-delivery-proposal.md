# 移行・段階別実装計画と受入条件（提案）

状態：提案、未着手。2026-12-11。今回の作業は設計のみ。既存の登録済みプログラム、ルーティン、種目、セッションを再登録しない。旧版・実績・ユーザー記録を消さない。アプリやDBを変更していない。

## 1. 移行原則と確認手順

- 本番作業前に担当者が対象repo/branch、DB/アカウント/環境、バックアップ・復元手順・マイグレーション履歴、現在のデプロイを確認。実データ件数・照合順序・DB性能は現状未確認。
- まずdev/stagingでバックアップから匿名化fixtureを作り、既存テーブル/行件数・ID・関連・版・数値・日時を記録。移行前後に不変条件を比較する。データ全件コピーを取込機能で代用しない。
- expand → detect → 明示解決 → backfill/切替 → contract（必要な場合のみ、別承認）の順。旧コードが動ける追加DDL、NULL許容、新規テーブル、軽量インデックスから。初回に旧列/テーブルをdropしない。
- 旧版に存在しない情報を推測して埋めない。例えば既存目標は領域のMatrix由来、既存YoyuTaskの状態は6値、見積には既定30が含まれ得る。新Issueへ自動変換する根拠にはならない。
- migration本体を大量書込・長時間lockにしない。データ補完の必要が出た場合はownerごとにchunk、dry run、実行記録、再実行安全性、異常時の停止を備えた専用Service/Commandを別途設計。

## 2. データごとの保持・移行

| データ | 初期移行 | 検証・禁止 |
|---|---|---|
| LifeArea、Goal/Metric、Matrix | 旧ID/セル/チェック保持。カテゴリー表示名のみ変更、Issueは任意分類/Goal参照。Matrixとの連携なし | 領域・目標を移し替えない。Matrix所属の分離は別PRで追加DDL、既存行true・セル保持 |
| RoutineItem / Routine / Step | 現状維持、候補選択とtracking snapshotを新規記録で強化 | 名前で既存をmerge/deleteしない、意味を変えるtracking変更に注意 |
| Program / 全Version / 処方 | 旧版・旧処方保持、V1互換。新規版にのみ厳密な規則 | DBにない週単位を推定修復しない、同名を再登録しない、表示計算の変更はfixture比較 |
| RoutinePlan / PlanStep | 現 Plan保持、版横断枠はread-only検査後に追加・設定 | 同一版/同日・異版/同日・手動計画を区別。自動削除・再生成なし |
| RoutineSession / Steps / Blocks / ActivityLog | 一切再登録・再計算しない。新規snapshot整備 | 件数、ID、元版、時間、計測値、単位、note、状態の比較 |
| YoyuTask、Focus、予定、Briefing、お金 | 既存機能維持。time blocks/actuals/categories/linkを新規追加 | 6値→8値自動変換、30分既定移植、外部予定/実績の双方向複製禁止 |
| KiokuMemory / ActionExport | 変更対象外、既存targetの意味・ID・receipt保持 | 新target/通知追加や既存記憶の自動登録なし |
| 取込下書き | 現行cacheのTTLまでは既存導線維持または再preview案内 | 既存キャッシュを成功扱いにしない。既存登録行はexternal IDを推測しない |
| Issue新規 | additive tablesのみ。本人が今後作成またはファイル投入 | 既存と重複候補がある場合は登録前に本人がリンク/別登録を判断 |

### 2.1 プログラム改版の具体的移行

1. read-onlyで(user, program, scheduled_on)を集計し、日付が過去・今日・未来、version、Plan status、関連Session件数、調整/ユーザー編集の判定可能な情報を報告（本番では今回実施していない）。手動Planは別。
2. 同日に単一の既存実行対象がある場合のみ occurrenceへリンクする候補。複数かつSessionあり、または手動編集か判定できない場合は conflict として一覧。最初の行・最新行を根拠なしで自動採用しない。
3. 新版に有効日を明示。プレビューで旧ready/未開始/未調整の候補、Sessionあり、既存future conflictを分けて表示。明示的に休養/選択肢スキップでarchiveされた日も保護し、単にarchivedだから再生成しない。実際に置き換える対象を本人が確認。
4. Program親と日付枠をロックし、プレビューrevision・Session未存在・手動調整/版を再検証。Txで新version、旧version superseded、対象旧Plan archive、日付枠の参照切替または新Planを生成可能にする。既存状態が変化したら全体rollback/再preview。
5. 実行対象TodayQueryは枠に紐付くready/in-progress等を選択し、旧archivedを履歴へ表示。Session/Plan/過去実績のリンクは変えない。日付前に既存版を利用する必要がある場合、effective_fromに基づく版解決を導入（従来のactive版1件だけでは不十分）。
6. 順次DAYは新版の開始順を定義する必要あり。旧版の回数から機械的に進めず、どのDAYから始めるか明示。旧日付の確定Planの後付け生成を抑制。将来の複数DAY/日を許す場合はoccurrence識別子を別提案。
7. 障害時は新機能フラグを無効にし、旧表示を保つ。ただし旧コードは版横断枠を見ないため切替後の無条件rollbackデプロイは不可。互換コードで新規書込を停止し調査/復旧。旧Planを一括unarchiveしない。データ復元は運用承認が必要。

### 2.2 ヨユウ・カテゴリーの非破壊移行

- 既存タスクのplanned_dateとestimate_minutesから開始/終了時刻を作らない。既定30分を実測にしない。外部予定キャッシュから時間枠を一括生成しない。旧時刻/接続/briefing/Focus/既存お金データは保持。
- 初回ヨユウ時間割は新規の手動枠0件でも使用可。外部busyは読取表示。未割当・外部情報不足・実績未記録を正しく表示。サンプル12区間をseedしない。
- 既存RoutineSession/IssueWorkLogを時間ログへコピーしない。本人が関連を選択した時だけ最小read DTOを使用。過去記録の関連は明示、DBの改版・削除・時刻変更で関連を自動付替しない。
- カテゴリーは表示名と既存IDの維持を先に実施。ヨユウのlocal分類は独立、既存共有IDを選択するだけ。Matrix所属フラグを採用する場合は既存セル数/項目内容/チェック状態/Goal FKを比較。新規非表示分類を作っても自動セル補完やHandに出ない、再表示で既存セル復元、初回既定生成と非表示の挙動をテスト。既存Matrixの内容には触れない。
- 新ルートは副作用のない読み取り。既存ProductSwitcher/feature selection/Deep linkを変えずに新機能を段階リリース、古いクライアントの解決は明示テスト。既存のキオク変更なし。

## 3. 実装順（順序のみ、日付/工数の仮置きなし）

| Stage / 分割PR候補 | 範囲 | 受入・次へ進む条件 |
|---|---|---|
| 0. 設計決定 | ADRと仕様確定、main/PR最新差分の確認、既存監査との重複照合 | 採用案・未決定事項決定、V1 fixture/既存Plan/Sessionを守る観点を共有 |
| 1A. #242 安全性 | transaction継続、種目互換候補、単位、桁数、suffix、未知項目、失敗テスト | R02, R03, R06, R07, R08, R10, R12, R14解決。誤マスタ再利用/ゼロ書込/rollback |
| 1B. #242 preview/commit | stable target・revision・receipt・再送・同時登録。既存V1の画面/動作維持 | R04, R05。並行2リクエストが1結果、異なる操作は明示、owner/期限/競合 |
| 1C. #243/処方表示 | #243の実機回帰、処方解決と汎用表示、必要なsnapshot | R01/R13、kg/bpm/min/reps/distance/text/未設定の表現、旧Plan変化なし |
| 2. 版と既存Plan | effective date、occurrence、検査・明示切替、過去の保存 | R09/R11、未来・過去・調整・Sessionあり・同日別Program、migration rehearsal |
| 3. Issue基礎 | additive schema/Policy/Enum/CRUD、親子、キー、フィルタ、コメント・履歴 | I01–I07/I10/I15。8状態、nullable、認可、競合、親子、旧機能 |
| 4. 課題取込 | 共通入力境界の実用抽出、Issue JSON/CSV、export、履歴・更新 | I11、V1 fixture継続、stable ID/clear、rollback/冪等/CSV安全 |
| 5. 課題管理UI | ボード/ガント/状況、PCグリーン業務UI、SP親子展開、共有フィルタ、5入口 | I08–I10/I16、未指定/片側日付、8状態件数、ProductSwitcher/旧設定/Matrix回帰 |
| 6. 作業/今日 | CD WorkPlanは日付のみ、Log、活動テンプレート/編集時種目選択、実績、repeat設定は別小PR | I12/I13。既存食事・記録・Matrix・練習の回帰。時刻枠をCDに持たない |
| 7A. ヨユウ時間枠 | 独立ナビ、時間枠CRUD、円形時計/タイムライン、外部予定読取 | Y01–Y04/Y10–Y12。旧タスク、秘書、お金保持。認可/競合/日跨ぎ |
| 7B. システム間参照 | 明示多対多リンク、関連CD実績の読取、カテゴリマッピング | I14、Y05–Y08/Y10。日付ずれ、二重集計、再関連/解除、Matrix独立 |
| 7C. 時間分析 | 日/週/月/年、実績手入力、予定比較 | Y06–Y09/Y12。集計分母、不明、競合、期間性能 |
| 8. 別途承認 | カテゴリー所属の分離、V2処方・repeat詳細等は採用判断後。新Kioku連携は今回対象外 | 既存ID・セル・過去実績保持 |

現行 [plan-import.md](../product/plan-import.md) の F/5-3（個人計画をファイル化、InstallElevenWeekProgramService/InstallViolinProgramService の固定計画データを分離）と F/5-4（GETから生成を切り離す）は別作業として Stage 2/6 と整合させる。既存IDの再登録をしない回帰を先に作り、未登録ユーザーのみが明示的に選んで導入できる仕組みにする。

Stage 1A/1B はユーザーが今回 #242 をマージするかに関わらず、作業開始時の実ブランチと差分に対して別途判断。#243を独立に回帰確認可能。設計検討とリリース作業を混同しない。

## 4. 受入テストの粒度（必須）

| ID | 受入条件 / 方法 |
|---|---|
| A01 | V1例・既存計画fixtureを読み取れる。DB旧版/実績のスナップショットが前後一致。main既存テスト + #242/243対象。 |
| A02 | Import途中例外でマスタ・子行・既存Program/active版・履歴を完全rollback。別接続の同時登録、通信切断再送、deadlock/unique、token失効、別userをFeature/integration。 |
| A03 | BPM/固定kg/百分率/時間/距離/個数/チェック/文章/週補足とPlan snapshotを比較。旧版手順を改版で書き換えない。 |
| A04 | 同名種目のカテゴリ/計測/有効状態不一致、候補複数、既存同名追加、単位/数値境界・長さ・未知項目。選択未確定は書込なし。 |
| A05 | 改版時、旧未来Plan（未調整・調整・実行中・完了・中止）、過去から今日、同日別Program/手動Plan。枠1件、履歴不変。stale時は409、書込なし。 |
| A06 | 全8状態をcreate/edit/search/export/import。継続と進行中、未確認と未着手を区別。未指定の期日/優先/見積はNULL、指定0は0。 |
| A07 | 親子循環、自分自身、他人のgoal/area/parent/plan、親のarchive時。所有者別にキー独立、同時採番はunique。 |
| A08 | 更新revision競合、コメント追加/訂正/履歴、アーカイブと復元。差分のbefore/after、actor/sourceを確認。 |
| A09 | JSON/CSV同一DTO、updateの欠損保持・null/clear解除、式注入安全、親子順序に依存しない。再取込時に既存課題/計画を増やさない。 |
| A10 | ガント未日付・片側日付、境界日/TZ、検索条件共有、ステータス別件数/親子母数/期限あり・なし。色以外でも状態を表示。 |
| A11 | 一つの課題の複数日作業、一課題の1日の複数作業、予定なし実績、作業doneでもIssue不変、継続中の繰り返し。リンク済みRoutine実績は1件のみ集計。 |
| A12 | 320/390/430px/PC、可変高さ、safe area、キーボード、既存テーマ、選択機能ON/OFF、iOS Capacitor、戻る/Deep link、下部ナビのタップ可。 |
| A13 | 最大ファイル・最大課題fixture、一覧ページング/ガント表示期間、DBクエリ件数・メモリ・レスポンスタイムを計測。非現実的な全件取得/N+1を避ける。閾値は実行環境基準を事前決定。 |
| A14 | ヨユウを未導入/無効にしてもCD課題/実行の今日が使える。キオク既存機能・連携は変更なし。 |
| A15 | 3製品の切替・各ナビ独立、Matrixの項目作成/変更/チェックでIssueが作成更新されない。Issue一覧/ボード/ガント/状況の変更でもMatrix不変。 |
| A16 | 旧4機能の選択/非表示、旧URL、active path、SP5項目・設定別枠、テーマ切替とグリーンscopeを確認。 |
| A17 | 時間枠・実績・外部予定・カテゴリー・明示リンクの受入Y01〜Y12（[ヨユウ仕様](../product/screens/yoyu-timetable-proposal.md)）。 |

実装時、単体テスト（Enum・schema/DTO・resolver）、Feature（認可・DB制約・Tx・履歴）、実DB同等のintegration（並行性）、Vue/JS（状態表示・条件・計算）と端末UI（実際のgeometry・操作）を使い分ける。regexの静的確認をUI動作検証としない。コードレビューは既存のQuery/Service/Policy/FormRequest責務、共通部品、型、null、例外、性能、日本語説明（役割/副作用）を確認。

## 5. 実装前の残課題

[ADR-0014 の未決定事項](../adr/0014-planning-and-issue-boundaries-proposed.md#5-実装前の未決定事項) をまず合意。加えて本番に存在する未来Planの件数/種類、単位不整合、DBドライバ・snapshot状態、iOS版実機・PHPテストを確認。そのための本番read-only監査/ステージング検証は次の承認された作業で行う。運用DBの変更やPRマージ・本番デプロイは今回の成果物に含まない。
