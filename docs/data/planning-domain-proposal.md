# 計画・課題・実行の将来ドメインモデル / テーブル設計

状態：利用者指定の3システム境界・Matrix独立方針を反映した提案（具体DDLは未承認）。2026-12-11。以下は新規・変更候補であって現行スキーマではない。[現行ER](../audit/2026-12-11-planning-current-state.md) と区別する。

## 1. 資料の意味・責務・ライフサイクル・正本

| 概念 | 問い | 正本 | ライフサイクル / 関連 |
|---|---|---|---|
| カテゴリー（旧領域） | 何の分野か | LifeArea（既存ID維持） | 分類名・色・有効状態。Matrix表示の所属と分類は別。ヨユウは任意のID参照で連携 |
| マトリクス | 方向性・現在・将来像 | MatrixRow/Cell/CellItem | 既存独立機能。課題の自動生成・進捗同期なし |
| 目標 | 何を実現するか | Goal/GoalMetric | 達成したい状態・指標・変更履歴、親目標。Issue/Programと関連 |
| 課題 | 何を解決・進めるか | Issue | 上記8状態、親子、期限任意。プログラムや目標に参照で関連 |
| プログラム | 期間内でどのように段階的に進めるか | Program / ProgramVersion | 版ごとにフェーズ・週・DAY・処方を確定、改版する。実行はRoutine基盤 |
| 活動テンプレート（旧ルーティン） | 繰り返し行う手順は何か | Routine/RoutineStep | 既定手順を更新、日付付き計画へ展開。実績とは別 |
| 種目マスタ | どの活動か/何で計測するか | RoutineItem | 名称・分類・計測方式・有効状態。目標値や日々の状態を持たない |
| 実行計画 | 指定日にどの手順と処方を実行するか | RoutinePlan/Step | template/版からsnapshot、調整、ready/archived。実行結果と分離 |
| 作業意図（日次の実行候補） | 何をどの日に取り組むか | IssueWorkPlan | Clear Dawnの日付・作業内容・見積・作業状態のみ。時刻なし、ヨユウ時間枠とは別 |
| 時間枠 | 何時から何時まで確保するか | YoyuTimeBlock | ヨユウのUTC区間・分類・外部予定との競合。課題/実行計画へ任意多対多参照 |
| 今日 | 今日何をする/したか | 日付指定のQuery結果 | Clear DawnのPlan・作業意図・実績を集約し関連枠のみ任意表示。新しい「TodayTask」テーブルは不要 |
| 実績 | 実際に何を行ったか | RoutineSession/Step/Block、IssueWorkLog、既存の記録系 | 実行中/完了/中止/実測。課題からの参照は可能だが数値をコピーしない |
| ヨユウ | どの程度時間/負荷に余裕があるか | Yoyu独自 task/時間枠/予定/時間ログ/設定 | 時間配分・時刻の正本、実績参照。課題・種目実績の正本ではない |
| キオク | 何を覚えていたか | Memory/KiokuActionExport | 記憶・関連・アクション出力。既存連携維持。新規課題化は今回対象外 |

Goal に課題を埋め込まない。Program を課題の子として作り直さない。同じ種目を呼び出す Routine と Program はマスタ共通だが、処方はそれぞれのコンテキスト固有。カテゴリー分類は既存ID維持。Matrix は既存の閲覧編集機能を維持する。IssueからMatrixCell/MatrixCellItemへのFK・必須参照を追加しない。Goalとの明示的な関連は任意であり、Goalが既存Matrix由来でも課題をMatrix列・項目に表示/同期しない。

## 2. 将来ER（追加分、既存の版/実績関係に重ねる）

```mermaid
erDiagram
    USERS ||--o{ ISSUES : owns
    LIFE_AREAS o|--o{ ISSUES : classifies
    GOALS o|--o{ ISSUES : targets
    ISSUES o|--o{ ISSUES : parent
    ISSUES ||--o{ ISSUE_COMMENTS : discusses
    ISSUES ||--o{ ISSUE_CHANGE_LOGS : audits
    USERS ||--o{ ISSUE_KEY_COUNTERS : allocates
```

```mermaid
erDiagram
    ISSUES ||--o{ ISSUE_WORK_PLANS : intends
    ISSUES ||--o{ ISSUE_WORK_LOGS : actuals
    ISSUE_WORK_PLANS o|--o{ ISSUE_WORK_LOGS : planned
    ISSUES ||--o{ ISSUE_ROUTINE_PLAN_LINKS : relates
    ROUTINE_PLANS ||--o{ ISSUE_ROUTINE_PLAN_LINKS : references
    ROUTINE_PLANS ||--o{ ROUTINE_SESSIONS : runs
```

```mermaid
erDiagram
    PROGRAMS ||--o{ PROGRAM_VERSIONS : retains
    PROGRAMS ||--o{ PROGRAM_DAY_OCCURRENCES : allocates
    ROUTINE_PLANS o|--o| PROGRAM_DAY_OCCURRENCES : current_plan
    PROGRAM_VERSIONS o|--o{ ROUTINE_PLANS : source
    ROUTINE_PLANS ||--o{ ROUTINE_SESSIONS : historical
```

```mermaid
erDiagram
    USERS ||--o{ PLANNING_IMPORT_BATCHES : owns
    PLANNING_IMPORT_BATCHES o|--o{ ISSUE_CHANGE_LOGS : provenance
    USERS ||--o{ ISSUE_EXTERNAL_KEYS : owns
    ISSUES ||--o{ ISSUE_EXTERNAL_KEYS : binds
    USERS ||--o{ PROGRAM_EXTERNAL_KEYS : owns
    PROGRAMS ||--o{ PROGRAM_EXTERNAL_KEYS : binds
```

最後の図は採用時の構造。Import batchの子は issue変更ログに限らず domain固有の結果参照を持つ。汎用業務レコードや polymorphic FK で業務本体を置き換えない。WorkPlan と YoyuTask を同期コピーしない。時刻はヨユウの枠にのみ保存する。

## 3. 新規テーブル詳細（案）

すべて新規業務IDはULID、user_idは既存users BIGINT。日時はUTC、日付はDATE、文字列はUTF-8。NULLは不明/未指定。所有者列を複製して入れる場合はFKとともに一致を保証。user削除の扱いは既存アカウント削除方針と統合。通常操作で親子の全削除はしない。以下の長さ・上限は採用候補、実DBに合わせて実装前に検証。

| テーブル | カラム・型（非NULLは明示） | FK / 制約 / インデックス |
|---|---|---|
| issues | id、user_id、issue_key varchar(32) 必須、不変、parent_issue_id?、life_area_id?、goal_id?、title varchar(255) 必須、description text?、status varchar(32) 必須、starts_on?/due_on? DATE、priority varchar(30)?、estimate_minutes unsigned int?、revision unsigned bigint default 1、archived_at?、created_at/updated_at | unique(user_id,issue_key)、unique(user_id,id)（複合FK用）、親 same user restrict、カテゴリー/目標 same owner restrict/明示解除。status8値、title trim非空、日付範囲、見積0以上、revision>0。index(user_id,status,archived_at,due_on,id)、(user_id,parent_issue_id,id)、(user_id,life_area_id,status)、(user_id,goal_id) |
| issue_key_counters | id、user_id、prefix varchar(12) NOT NULL、next_number unsigned bigint NOT NULL | unique(user_id,prefix)。Txで行ロックし採番、欠番許容、キー再利用なし。初期prefixはシステム固定案 |
| issue_comments | id、user_id、issue_id、body text NOT NULL、revision default1、deleted_at?、timestamps | FK issue restrict/owner一致、index(issue_id,created_at,id)。削除は論理、body上限例10000、訂正は変更ログに保存 |
| issue_change_logs | id、user_id、issue_id、actor_user_id?、import_batch_id?、action varchar(32)、changes JSON NOT NULL、recorded_at | issue restrict/owner一致、batch nullable、index(issue_id,recorded_at,id)。app通常操作はappend-only、差分はフィールド名とbefore/after、機微データの保存範囲とアカウント削除は別途定義 |
| issue_work_plans | id、user_id、issue_id、scheduled_on DATE?、estimate_minutes unsigned int?、status varchar(24) NOT NULL、title_override varchar(255)?、note text?、revision、timestamps | issue restrict/owner一致、index(user_id,scheduled_on,status,id)、index(issue_id,scheduled_on)。時刻のカラムなし、日付はClear Dawnの実行対象日（予約ではない）。stateは作業用のみ、日付なし可 |
| issue_work_logs | id、user_id、issue_id、issue_work_plan_id?、worked_on DATE?、started_at/ended_at timestamp?、actual_minutes unsigned int?、note text?、revision、timestamps、voided_at? | FK issueとplan owner/issue一致、index(user_id,worked_on,id)、index(issue_id,worked_on)。日付不明は当日集計対象外、時間未知NULL、既存の記録を消さず訂正差分を保存 |
| issue_routine_plan_links | id、user_id、issue_id、routine_plan_id、timestamps | unique(issue_id,routine_plan_id)、同owner、FK restrict。単一の活動実績はRoutineSessionのみを正とし重複WorkLogを作らない |
| issue_external_keys | id、user_id、namespace varchar(64)、external_key varchar(128)、issue_id、timestamps | unique(user_id,namespace,external_key)、same-owner restrict、index(issue_id)。空白/大文字小文字の扱いをスキーマで固定する |
| program_external_keys（V2） | id、user_id、namespace varchar(64)、external_key varchar(128)、program_id、timestamps | unique(user_id,namespace,external_key)、same owner。V1のlocal refは外部キーにしない |
| planning_import_batches | id、user_id、kind/schema_version、idempotency_key varchar(128)、payload_sha256 char(64)、preview_fingerprint char(64)、status enum相当、result_summary JSON?、created_at/committed_at? | unique(user_id,kind,idempotency_key)、index(user_id,created_at,id)、resultはkindごとの契約（作成/更新IDとrevision等）。raw資料は既定で保存しない |
| program_day_occurrences | id、user_id、program_id、scheduled_on DATE、current_plan_id?、revision、timestamps | unique(user_id,program_id,scheduled_on)、unique(current_plan_id)、FK Program/Plan restrict・ownerと版のprogram一致。nullは枠未割当/明示取り消し、状態理由を別に記録する設計検討 |

既存 ProgramVersion への追加案：`effective_from DATE?`（旧版はNULLで意味不明、starts_on をそのまま移行値にしない）、同時activeの制約はプログラム親行ロックと active 版ポインタまたは一意制約で保証。採否は版移行時に決める。種目の新規 tracking_type_snapshot（PlanStep/SessionStep、nullableで追加）と将来の週別処方単位/amountの専用列も別 migration として検討。金額・体重等の他ドメインとは共通数値表にしない。

### 3.1 制約で守れない業務条件

- ULIDを知っていることは認可ではない。子・リンク・import batch・exportのすべてを認証userでscopeし、DB複合FKが使える箇所はさらに防御。既存親表との複合FKに必要なunique追加は既存DDLを検証し別PRで行う。対応できないDBでは親ロックとサービス検証が必須。
- 親階層（最大2段提案）/cycle、親移動、親のアーカイブは user単位の関連行ロックまたは親ロック（並行移動の検証含む）。親archive時は子を暗黙archiveせず、再親・一括選択・キャンセルを提示。
- optimistic revision：更新文の WHERE id/user_id/revision、1行変更で成功、0行は409相当。関連辺やコメントの変更をどこまで同revisionに含めるかを契約化。コメント追記と独立編集は別revisionとしてもよい。
- DBのCHECK対応を検証。アプリ側Enum + FormRequest + Serviceでも制約を守り、直接取り込み経路がすり抜けないようにする。
- 上限案：description 20000文字、title255、priority30、見積/実測分は0〜525600、本文/行/総件数の制限。0分とNULLを区別。課題の期日を未指定ならNULL、既存 Yoyu の30分既定は適用しない。

## 4. 日次集約の責務・参照方向

```mermaid
flowchart TD
    P["RoutinePlan / Session"] --> T["Clear Dawn 実行・練習の今日"]
    W["IssueWorkPlan / WorkLog"] --> T
    I["Issueの情報"] --> T
    Y["ヨユウ時間枠"] -. "関連済み時刻のみ" .-> T
    T --> S["Clear Dawn各業務Service"]
```

マトリクスは /dashboard の独立入口。既存のMatrix Current→ClearDawnHand参照は維持するが、Issueとは自動連携しない。「今日」を書き込むAPIを作らない。CD日次集約はCDの対象と実績を表示し、リンク済みヨユウ枠の時刻は必要に応じて読み取り。ヨユウの単独タスク/カレンダーを全件表示しない。時刻編集はヨユウへ誘導、実行/課題変更はClear Dawn。リンク付きRoutinePlanをWorkLogへ複製せず、同一Sessionは一回計上。既存GET生成は互換の導線から明示Serviceへ段階移行、Queryは読み取り専用。

キオクは変更対象外。既存ActionExport/Recallとデータを保持。今回新ターゲット/通知機構を追加しない。ユーザーがキオクとの連携を拡張する場合は別設計・承認。

## 5. 版/処方/実績の不変条件

1. ProgramVersionの確定済み処方と履歴は保持。新規改版で旧版の実行記録を再生成しない。
2. 現行uniqueは版内。同一Program同日の実行対象は1枠という既存生成仕様を将来の版横断exact constraintにする案（異なるProgramや手動RoutinePlanは同日複数可）。将来複数DAY/日を要件とするなら枠識別子を追加する別ADR。
3. 新版の適用日以降で未開始・ユーザー未調整の旧Planは、件数・置換対象をプレビューして本人が承認した分だけarchive/枠を差し替える。開始済・終了済・中止を含めSessionがあるPlan、手動調整済のPlanは自動置換しない。旧Planは検索・履歴で参照できる。
4. Plan/Sessionに処方の意味と単位、tracking種別を新規snapshot。既存の実績のtrackingは当時値を復元できる証拠がある場合のみ補完、不明なら legacy/unknown 表示（新しい値を過去と偽らない）。
5. 重複や既存の単位不整合は非破壊の調査対象。値を推定して修正しない。

実際の移行・段階は [移行・実装計画](../design/planning-migration-and-delivery-proposal.md)。

## 6. ヨユウの時刻・参照・時間集計（追加設計案）

### 6.1 連携境界

同一Laravel、認証、DBの独立3ワークスペースを維持する。業務サービスの所有権はシステムごとに異なる。別サービス/別DBへの物理分割は不要。ヨユウは必要な対象のID/名称/状態/日付、終了実績の時間情報のみ取得する。Clear Dawnは関連枠の時刻/IDのみ取得する。API/DTO公開契約であり、他ドメインのモデルの更新を許すものではない。

```mermaid
erDiagram
    YOYU_TIME_BLOCKS ||--o{ YOYU_BLOCK_ISSUE_LINKS : connects
    ISSUES ||--o{ YOYU_BLOCK_ISSUE_LINKS : refers
    YOYU_TIME_BLOCKS ||--o{ YOYU_BLOCK_WORK_LINKS : connects
    ISSUE_WORK_PLANS ||--o{ YOYU_BLOCK_WORK_LINKS : refers
    YOYU_TIME_BLOCKS ||--o{ YOYU_BLOCK_PLAN_LINKS : connects
    ROUTINE_PLANS ||--o{ YOYU_BLOCK_PLAN_LINKS : refers
    ROUTINE_PLANS ||--o{ ROUTINE_SESSIONS : actual
```

```mermaid
erDiagram
    USERS ||--o{ YOYU_TIME_CATEGORIES : owns
    LIFE_AREAS o|--o{ YOYU_TIME_CATEGORIES : optional_mapping
    YOYU_TIME_CATEGORIES o|--o{ YOYU_TIME_BLOCKS : classifies
    USERS ||--o{ YOYU_TIME_BLOCKS : owns
    USERS ||--o{ YOYU_TIME_ACTUALS : owns
    YOYU_TIME_CATEGORIES o|--o{ YOYU_TIME_ACTUALS : classifies
    YOYU_TIME_BLOCKS o|--o{ YOYU_TIME_ACTUALS : optional_reference
    YOYU_TASKS ||--o{ YOYU_BLOCK_TASK_LINKS : refers
    YOYU_TIME_BLOCKS ||--o{ YOYU_BLOCK_TASK_LINKS : connects
```

外部カレンダーは既存YoyuCalendarEventのキャッシュを時間割へ投影する（新枠にコピーしない）。CD実績はRoutineSessionとIssueWorkLogを必要に応じて投影する（YoyuTimeActualには複製しない）。時刻不明の実績を勝手に区間へ変換しない。

### 6.2 候補DDL

PK ULID、user_id BIGINT、timestamps、owner一致を全テーブルで保証。TIMEではなくUTC開始/終了と入力時のIANA timezoneを保持。集計時には指定したレポートTZで日境界を決め、元日時を書き換えない。以下は追加案、既存DBを変更していない。

| テーブル | 属性 | 制約 |
|---|---|---|
| yoyu_time_categories | id,user_id,life_area_id?、local_name varchar(128)?、color?、allocation_kind(sleep/other)、sort_order、is_active、revision | shared参照があればlocal_nameなしで共通名を表示可、両方なし不可。local_nameは時間固有の分類/小分類。睡眠判定は明示のallocation_kind（名称による推測なし）、参照変更は明示。index(user_id,is_active,sort_order) |
| yoyu_time_blocks | id,user_id,title varchar(255),category_id?,starts_at datetime,ends_at datetime,timezone varchar(64),status(planned/cancelled),note?,revision,timestamps | ends_at>starts_at、index(user_id,starts_at,ends_at)、(user_id,status,starts_at)。主枠の重複書込はuser行等で直列化・再検証。同名再登録防止ではなくrequest ID/receiptで再送防止。取消は状態変更で履歴保持 |
| yoyu_block_issue_links | id,user_id,time_block_id,issue_id,linked_at,unlinked_at? | unique(time_block_id,issue_id)、owner一致、両方向index。解除は論理・再関連で履歴、ケースごとのaudit |
| yoyu_block_work_links | 同上、issue_work_plan_id | unique(time_block_id,issue_work_plan_id)、owner一致 |
| yoyu_block_plan_links | 同上、routine_plan_id | unique(time_block_id,routine_plan_id)、owner一致。改版で別Planへ黙って付け替えない |
| yoyu_block_task_links（短期タスク対応） | 同上、yoyu_task_id | unique(time_block_id,yoyu_task_id)、既存Task削除は参照の扱いを互換Serviceで明示。Task自体を時刻枠へ一括変換しない |
| yoyu_time_actuals | id,user_id,time_block_id?,category_id?,title,start_at?,end_at?,worked_on DATE?,actual_minutes?,timezone?,revision,voided_at?,timestamps | timezone付き実時刻ならend>start、時間は経過から算出（duration-onlyなら分だけ保存）、時刻不明はグラフ面積に加算しない。index(user_id,start_at,end_at)、(user_id,worked_on)。ヨユウ単独の実測/手入力のみ |
| yoyu_time_change_logs | id,user_id,entity_type,time_entity_id,action,changes JSON,recorded_at | audit用、元業務データの汎用テーブルではない。owner/serviceでtypeを限定、index(user_id,recorded_at) |
| yoyu_time_receipts（または既存import receiptを用途が合う場合のみ共通化） | id,user_id,request_key,operation,payload_hash,result_id,created_at | unique(user_id,operation,request_key)、同内容retryは同結果、異内容は409 |

外部予定の分類は初期に「外部予定（分類未設定）」として扱う。ユーザーによる分類が必要なら yoyu_calendar_event_labels(user_id,calendar_event_id,time_category_id,revision; unique(user_id,calendar_event_id)) を別追加。プロバイダのsync/upsertで消えないアプリ所有の属性として保持、繰り返し予定の一括分類は別要件。異種targetへのFKを単一target_type/idで曖昧にしない。監査ログだけはtype付きでよい。

### 6.3 多対多・実績スコープ

- 枠の長さは一件のyoyu_time_blocksから計算。関連件数を掛けない。複数のPlan/Issue/WorkPlanが同じ枠に入る。1対象が複数枠に入る。関連は予定の時間配分そのものではない。
- 1枠で各実行に何分を個別に確保するかを初期は保存しない（90分を内部に分割したい場合は別枠または後続 allocation 仕様）。関連ラベルで数学/英単語を列挙し、個別の予定60/30分は明示された見積として表示できるが、枠の90分とは加算しない。未指定を均等割りしない。
- ActualFact型候補: source_type (routine_session / issue_work_log / yoyu_time_actual), source_id, started_at?, finished_at?, duration_seconds?, local_date?, category_ref?, source_status, source_revision/updated_at。明示リンクで取り出せる事実のみ。Issue直接リンクは関連枠のローカル日付範囲に該当するIssueWorkLog/関連PlanのSessionに限定（全過去履歴を取得しない）。WorkPlan/Planの直接リンクはその対象の実績のみ、選択期間と重なる時刻の実績または対象日のduration-only実績を取得。日付不明は集計せず対象詳細でのみ表示。同一RoutineSessionにIssue/Plan経由の両方から到達してもtype+idで一回。IssueWorkLogをRoutineSessionのコピーとして作らない。
- 実績が複数枠に関係すればUTC区間と枠の交差で「枠内実績」を計算し、各経過区間を一回だけ割当。枠外実績は別表示・期間実績として元データから一回計上。枠内は時間枠の明示カテゴリを採用、枠外は実績固有の分類が同ownerの時間カテゴリへ一意に解決される場合だけ使用し、未設定/複数候補は未分類。同時刻の異なる主実績は競合として別分類。初回は元の実績訂正で解消。主実績/副活動の個別選択を保存する仕組みは後続仕様で、候補ID・区間fingerprint・変更履歴・元実績変更時の再確認を定義する。時刻なしの場合は枠内外を判定しない。関連外のCD実績をヨユウの全履歴へ黙って公開しない（将来の任意ON設定は別要件）。
- 終了済みSessionから取得する経過時間は開始と終了の差。中止/中断の意味はsource_statusで保持。アクティブ実測時間が別途存在すれば別指標として表示。実績の訂正は元システムへ、時刻枠の変更はヨユウへ。枠を消す場合はcancel、リンク・履歴保持。取消枠は予定集計から除くが、関連済みの確定実績を取消だけで消さない。リンク解除は今の表示/集計範囲から外す利用者操作として明示し、履歴を残す。元データarchive済みは「参照対象終了/利用不可」、自動削除/状態変更/再関連は禁止。
- 現行DeleteRoutinePlanServiceはSessionなしのPlanを物理削除し、HomeController::destroyTaskもYoyuTaskを物理削除する。新FKだけを追加すると既存削除を壊す。リンクなしは現行どおり。リンクありは影響件数を表示して明示確認し、owner/ revisionを再検証、同一Txで参照の解除と履歴（削除前の対象ID）保存後に既存削除Serviceを呼ぶ。削除した対象へのFK行は残さず、履歴にのみIDを残す。Session付きPlan削除禁止は維持。枠自体は残す。既存クライアントが確認なしで削除した場合はconflictと案内。
- 関連先候補はowner条件と状態、対象日、ページ制限で検索。異なるuserへの漏えいを防ぐ。古いプレビューは再検証、日時updateとリンク変更はrevision/lockの下で保存。大量の日/週/月/年集計は期間overlap index、範囲上限、cursor/日ごとの計算と必要性確認後のキャッシュ。cacheに正本を移さない。

## 7. カテゴリー共通化の検討と推奨

現行LifeAreaはID、user_id、名称、色、順序、is_active、soft delete。CreateLifeAreaServiceは作成と固定MatrixRow分のセル生成を同一Tx、InitializeMatrixBoardServiceは全非削除領域のセル欠損修復、GetMatrixBoardQueryはactive領域の列を取得、DeactivateLifeAreaServiceは非表示にするだけ。Goalの領域はmatrix_cell_id経由。RoutineItemのlife_area_idと独自のRoutineItemCategory enumは別（種別・計測互換を保つ）。YoyuTask.categoryは文字列で、Yoyuの金銭カテゴリは別用途。よって既存DBを単純な共通カテゴリ表に置換すると影響がある。

| 案 | 長所 | 問題 | 判断 |
|---|---|---|---|
| すべてLifeAreaを無条件共有 | 既存ID/分類を使える | ヨユウで睡眠/準備を作るだけでMatrixに列が増える。金銭等の意味が混ざる | 不採用 |
| 新共通categoriesに全行移行 | 完全な共通レジストリ | 既存Matrix/Goal/活動のFK・初期化・移行リスク、二重編集 | 初期不採用 |
| 既存LifeAreaをCDカテゴリーIDとして使い、ヨユウ時間分類は任意マッピング | ID・既存関連を守り、睡眠等だけを独立にできる | 共有先の名称変更/無効化ルールが必要 | 推奨 |
| 完全独立の分類 | 影響最小 | 同じ「野球」等を横断比較しづらい | 未連携の既定として許可 |

提案の具体化：CD設定画面の表示「領域」→「カテゴリー」。物理名は life_areas のまま、既存ULID維持。Issueで選択可、未分類可。ヨユウでは独立分類を作り、必要なら本人が既存 life_area_id を選択する。名前だけの結合・自動コピー禁止。共有参照だけの名称はLifeAreaから読み取り、Yoyu固有のサブ名は local_name を正として保持。例: 既存「野球」＋ヨユウ「筋力トレーニング」。睡眠は共有先なしでよい。Kiokuのタグ/分類、お金カテゴリは触らない。

**Matrix所属の切り離し（別PRで採用判断）**：CDでも課題用カテゴリーを追加しただけでMatrix列が必ず増えることを避けるため、life_areas.matrix_visible BOOL default true の追加案。既存全行trueで表示もセルも保持。カテゴリー設定で「マトリクスにも表示」明示スイッチ、既存Matrixから追加時はtrue、一般分類からはfalseを提案。falseでも過去セル・Goal・記録は消さず、true再選択で欠損セルのみ補完。is_active（分類有効）とmatrix_visible（表示所属）を混同しない。CreateLifeAreaService、InitializeMatrixBoardService（整合検査・欠損補完・初回既定4領域）、GetMatrixBoardQuery、ClearDawnHandServiceの全経路を同じ所属条件に変更する必要がある。初回既定生成は現行の「過去に領域を作ったか」規則を勝手に変えず、オンボーディング/初回カテゴリー作成前の挙動をfixtureで決める。画面/初期化を変える実装前までは既存LifeAreaのみ使用し、新規カテゴリー作成に伴う既存Matrix列追加を明示。過去ID移植やMatrixの改修を課題CRUDの必須条件にしない。

共有ID無効/削除時は過去分類の参照を維持し（hard deleteは通常操作にしない）、これからの選択候補から外す。分類変更で過去分析を現在ラベルに再集約するか当時分類snapshotを保持するかは、既定「安定ID・区間時に指定したカテゴリID、表示名は現在名、分類付け替えは明示・履歴保持」。共有マッピング変更による過去の再集計は確認、必要なら適用日付き mapping versionを別設計。カテゴリの作成/非表示・名前変更は課題自動生成・Matrix本文・プログラム処方・時刻枠に副作用を持たせない。

## 8. API・Serviceの境界（案）

- ヨユウのGET /yoyu/timetable、/schedule、/time-analysis：専用Query（DB/cacheのみ）、日付/TZ/期間/分類の検証、共有区間計算Service。既存briefingや外部同期を閲覧時に発火させない。
- POST/PATCH /yoyu/time-blocks、POST /{block}/cancel、POST/DELETE /{block}/links（typed target）、POST/PATCH /time-actuals：Yoyu配下FormRequest/Policy/Service、revision、同owner、Tx、receipt・差分履歴。
- Clear Dawnの候補公開は限定Query/DTO、read-onlyアダプター。ページリンクでCD固有の編集へ。CDから「時間枠を確保する」はヨユウのフォームに明示対象を渡して遷移、時刻入力/保存はヨユウで行う。片方が未導入でも単独利用できる。
- 既存同一アプリでは内部Service呼出で十分。独立APIネットワーク/メッセージブローカーは導入しない。将来別アプリ化してもDTO契約・認可境界を再利用する。

## 9. 活動テンプレートと繰り返し（補足案）

Routineは手順テンプレートとして既存ID/処方/種目を維持。既存の手動計画化はそのまま。プログラムは版に基づく週/DAY処方、テンプレートの定期実行は別の生成責務。繰り返し設定は日付単位で、ヨユウの時刻を自動生成しない。

| 候補テーブル | 属性・制約 |
|---|---|
| routine_repeat_rules | id,user_id,routine_id,enabled,starts_on DATE,ends_on DATE?,timezone,frequency(初期weekly),weekdays（1..7の重複なし集合）,revision。週の何曜日かは明示設定、暗黙の毎日化なし |
| routine_repeat_occurrences | id,user_id,repeat_rule_id,scheduled_on DATE,routine_plan_id?,status(active/skipped/cancelled),revision。unique(rule_id,scheduled_on)、Plan unique参照、owner一致 |

初期は曜日選択＋適用期間のみ。開始/終了日・休養の扱い・同日に手動Planがある場合の扱いをプレビュー。スキップは状態記録し再生成しない。ルール改定時は未開始・未調整かつ未確定の未来分だけ確認して差替え、Sessionや過去を維持。生成Serviceは明示の操作/ジョブ境界、同日再送は一枠（異なるルール/Programと同日の複数活動は可）。表示上の重複候補を利用者へ通知し、計画の自動統合なし。具体的repeat契約は活動改修時の別PRで確定、既存Routineにルールを勝手に作らない。ヨユウの繰返し時間割は別要件。
