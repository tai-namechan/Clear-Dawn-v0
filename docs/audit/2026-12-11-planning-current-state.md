# 2026-12-11｜計画・実行・課題管理の現行調査

状態：調査記録（現行事実）。提案は別文書。DB・本番・コードの変更なし。

## 1. 調査基準

| 対象 | 固定コミット | 状態（取得時） |
|---|---|---|
| main | [cf35cac3be9aa1cbde35ea0221f9ee441f24b512](https://github.com/tai-namechan/Clear-Dawn-v0/tree/cf35cac3be9aa1cbde35ea0221f9ee441f24b512) | #241 の取り込み仕様あり、取り込み実装はなし |
| [#242](https://github.com/tai-namechan/Clear-Dawn-v0/pull/242) | 2fbc8d871833814bd452b3b55a8c899017d6e49e | open / 未マージ |
| [#243](https://github.com/tai-namechan/Clear-Dawn-v0/pull/243) | ce35f3c561f3e4a199ce17380d287a91336ba535 | open / 未マージ |

各 PR は同じ main を基準に別々に確認した。実行環境のスキーマ、データ件数、デプロイ状態、DB ドライバ・照合順序は未確認。以下の DB 制約はマイグレーションから読み取ったもの。現状の設計文書と実装に差があれば実装の事実を記述した。個人データの取得はしていない。

既存の ADR-0001/0002（ULID、user_id 所有者）、0005（Query/Service）、0006/0007（計画・実行の分離）、0011（5種類のデータとルール）、0012（プログラム層）を維持する前提。

## 2. 機能とデータの正本

| 機能 | Model / データ | 役割と現状 | 主な経路・テスト |
|---|---|---|---|
| 領域 | LifeArea / life_areas | ユーザー単位の分類、色、順番、有効状態。領域作成で Matrix セルも用意。無効化と物理削除は別 | LifeAreaController → Create/Update/Reorder/Deactivate/ReactivateLifeAreaService、LifeAreas、LifeAreaTest |
| 目標 | Goal、GoalMetric、GoalChangeLog | 達成したい状態、親目標、Matrix セルとの関連、期日・優先度・理由・指標。Goal に直接 life_area_id はなくセル経由。指標の目標値と記録値は別。目標の子は課題ではない | GoalController/GoalMetricController → GetGoalsQuery/GetGoalQuery・Create/Update/DeleteGoal(Service)、GoalMetric 各 Service、Goals/Index・Show、GoalTest |
| プログラム | Program、ProgramVersion、Phase、Week、DayTemplate、ChoiceGroup/Option、DayStep、StepItem、WeekItemPrescription、Constraint、MetricTarget、Attachment | 複数週の計画と改版。ルーティンの実行基盤を使用。goal_id は任意。現行 main の画面は一覧・詳細・ロードマップ・改版で、任意のファイル取り込みは #242 | ProgramController → GetProgramsQuery/GetProgramDetailQuery/GetProgramRoadmapQuery/ReviseProgramVersionService、Programs/Index・Show・Roadmap、ProgramTest/ProgramVersionReviseTest/ProgramInstallTest/ViolinProgramInstallTest |
| 種目マスタ | RoutineItem | 種目の意味・分類・計測方式・標準単位・既定動画。処方や当日の完了フラグの正本ではない | RoutineItemController → GetRoutineItemsQuery/GetRoutineItemQuery、Create/Update/DeleteRoutineItemService、RoutineItems/Index・Show、RoutineItemTest |
| ルーティン | Routine、RoutineStep | 繰り返し使用する手順・既定処方・並び順。実行日を持つ Plan とは異なる | RoutineController/RoutineStepController → GetRoutinesQuery/GetRoutineEditorQuery、Create/Update/Delete/Reorder 各 Service、Routines/Show、RoutineTest |
| 実行計画 | RoutinePlan、RoutinePlanStep | 日付付きの実行指示。手動作成、ルーティンから複製、プログラムから生成。目標値セット・量・単位・動画等を保持。プログラムの版・週・DAY・選択肢を保持 | RoutinePlanController/RoutinePlanStepController/ProgramPlanController → Create/Update/DeleteRoutinePlan(Service)、GenerateProgramDayPlansService、プラン調整・選択サービス、RoutinePlanTest/ProgramDayPlanGenerationTest |
| 実績 | RoutineSession、RoutineSessionStep、RoutineBlockLog、ActivityLog | 実行開始時に Plan の情報を複製し実測を別に保存。ブロック単位の記録、完了・スキップ、時間/RPE/痛み等。実行済みの Plan は削除不可。活動履歴は別途参照 | RoutineSessionController/RoutineSessionStepController/RoutineBlockLogController → Start/Complete/AbortRoutineSessionService、Record/Update/DeleteRoutineBlockLogService、GetRoutineSessionQuery/GetActivityHistoryQuery、RoutineSessionTest/HistoryTest |
| 今日 | 永続テーブルではなく画面の読み取り集約 | TOP Matrix の「今日」と、練習の「今日」系表示が併存。日付軸の Plan・Session・推奨を読む。現状は GET /routines で日次計画生成・ルール評価も実行 | DashboardController、TodayController（/today は /routines に誘導）、RoutineController::index、GetTodayQuery/GetTodayOpsQuery、TodayOpsPhaseTest/DashboardTest/todayPlanDisplay.test.mjs |
| ヨユウ | YoyuTask、YoyuFocusItem、YoyuCalendarEvent、YoyuBriefing | 日々の作業と余裕。課題階層・課題キー・8状態はない。Google 予定は別ソースのキャッシュ。作業から目標・計画への FK なし | app/Http/Controllers/Yoyu/HomeController、app/Domain/Yoyu/Services/YoyuTaskListQuery、ConvertFocusItemToTaskService、BriefingContextBuilder、YoyuFocusAndTaskRulesTest/BriefingContextBuilderTest |
| キオク | Memory、KiokuActionExport | 記憶とアクションの関連。同一記憶・同一対象の出力は再利用。ヨユウはタスク作成、Clear Dawn は提案用の文脈マークのみ | app/Domain/Kioku/Services/MemoryActionExportService、app/Http/Controllers/Kioku/MemoryExportController、MemoryExportTest |
| JSON 取り込み | #242 のキャッシュ下書き＋既存 Program/RoutineItem 系 | 形式検証→プレビュー→版/別プログラム選択→保存。V1 に外部永続 ID・CSV・エクスポート・取り込み履歴なし | ImportPlanService/PlanImportValidator/PlanImportPreview/PlanImportDrafts、Programs/Import.vue、ProgramImportTest/PlanImportValidatorTest/planImport.test.mjs |

上記 Controller / Query / Service は原則 `app/Http/Controllers`、`app/Queries`、`app/Services`、Model は `app/Models`、Vue は `resources/js/pages`、テストは `tests/Feature`（JS は `tests/JavaScript`）。ヨユウ・キオクは Domain 配下に独自 Model/Service を持つ。

## 3. HTTP・認可・画面境界

- `routes/web.php` のログイン済み・メール確認済みのグループ内で、領域・目標・練習・計画を扱う。Laravel + Inertia/Vue。JSON を返す操作があっても、その全てが公開 REST API という意味ではない。
- GET/POST /life-areas、PATCH/DELETE /life-areas/{lifeArea}、restore/reorder。GET/POST /goals、GET/PATCH/DELETE /goals/{goal}、指標 CRUD。GET /programs、/{program}、/{program}/roadmap、POST /{program}/versions。
- /routines、/routine-items、/plans、/sessions、/session-steps、/blocks で CRUD・実行。/today/checkin、/today/symptoms、/today/program-choice、/plans/{p}/today-adjust は日次運用。
- Policy・FormRequest・Query/Service の ownership を確認。例：Store/UpdateGoalRequest は parent_goal_id/matrix_cell_id を user_id 条件付きで検証し、更新時は自身を親にする指定も拒否。多段循環の完全な保証を本調査では実証していない。親や子に user_id がある・ない構造が混在するので、単に ULID が知れないことを認可にしない。主な回帰テストは UserScopeFailClosedTest と各機能テスト。
- `routes/yoyu.php`: GET /yoyu、POST /yoyu/tasks、PATCH/DELETE /yoyu/tasks/{task}、POST/PATCH focus 等、Calendarのconnect/callback/sync/disconnect。Yoyu/Index.vue。
- `routes/kioku.php`: POST /kioku/memories/{memory}/export/yoyu または /export/clear-dawn。MemoryExportController。各機能の画面/feature flagを経由。
- 実行画面は Plans/Show.vue、Sessions/Show.vue、履歴は History/Index.vue、Dashboard.vue、LifeAreas/Index.vue。
- `routes/api.php` の現状は Kioku capture token 認証の captures。今後のアプリ向け API を意味する契約はまだない。
- 共通ナビ `resources/js/lib/clearDawnNavigation.mjs` では /dashboard、/meals、/records、/routines が主要導線。PC / SP で共有。設定や機能の表示可否は AppFeature と enabledFeatures の制御を経由する。現在の iOS 仕様は [Capacitor](../product/ios-app.md) であり、SwiftUI 移行は本件の前提にしない。

## 4. ステータスと計測 Enum（main の値）

| 対象 | 永続値 |
|---|---|
| GoalStatus | draft / active / achieved / abandoned |
| GoalMetricDirection | increase / decrease / range |
| ProgramStatus | draft / planned / active / completed / aborted |
| ProgramVersionStatus | draft / active / superseded |
| PhaseIntent | base / deload / intensify / taper / test |
| DayAssignmentMode | weekday_fixed / sequential / fallback |
| ProgressionMode | fixed / weekly / percent |
| RequiredLevel | required / recommended / skippable |
| DayPriorityTier | never_cut / keep / cut_ok |
| RoutineItemCategory | strength / baseball / mobility / care / music / study / life / other |
| TrackingType | weight_reps / reps / duration / distance / check / count / text |
| RoutinePlanStatus | draft / ready / archived |
| RoutineSessionStatus | in_progress / completed / aborted |
| RoutineSessionStepStatus | pending / completed / skipped |
| YoyuTaskStatus | inbox / planned / doing / done / snoozed / cancelled |

これらは既存値である。新規課題の8状態へ暗黙変換できない。ProgramStepKind は preparation / movement / power / throwing / strength / accessory / arm_care / conditioning / cooldown / technique / reading / repertoire / review。PlanGenerationSource は program / manual。StepPurpose は prep / movement / power / strength / care / practice / study / review / other。各 Enum が正で、画面に再定義しない。

## 5. 現行 ER：主要関係の分割図

図は FK と所有・参照の主要関係（管理用末端属性は表に記載）。右側の子に NULL が許される FK は親側 `o|`。論理的な投影・外部サービスとの関係は FK と区別する。

### 分類・目標

```mermaid
erDiagram
    USERS ||--o{ LIFE_AREAS : owns
    LIFE_AREAS ||--o{ MATRIX_CELLS : classifies
    USERS ||--o{ MATRIX_CELLS : owns
    MATRIX_ROWS ||--o{ MATRIX_CELLS : row
    MATRIX_CELLS o|--o{ GOALS : links
    USERS ||--o{ GOALS : owns
    GOALS o|--o{ GOALS : parent
    GOALS ||--o{ GOAL_METRICS : measures
    METRICS ||--o{ GOAL_METRICS : definition
    GOALS ||--o{ GOAL_CHANGE_LOGS : changes
```

### プログラム

```mermaid
erDiagram
    USERS ||--o{ PROGRAMS : owns
    GOALS o|--o{ PROGRAMS : targets
    PROGRAMS ||--o{ PROGRAM_VERSIONS : versions
    PROGRAM_VERSIONS ||--o{ PROGRAM_PHASES : phases
    PROGRAM_VERSIONS ||--o{ PROGRAM_WEEKS : weeks
    PROGRAM_PHASES ||--o{ PROGRAM_WEEKS : groups
    PROGRAM_VERSIONS ||--o{ PROGRAM_DAY_TEMPLATES : days
    PROGRAM_VERSIONS ||--o{ PROGRAM_CONSTRAINTS : rules
    PROGRAM_VERSIONS ||--o{ PROGRAM_METRIC_TARGETS : targets
    METRICS ||--o{ PROGRAM_METRIC_TARGETS : defines
    PROGRAM_VERSIONS ||--o{ PROGRAM_ATTACHMENTS : files
    USERS ||--o{ PROGRAM_ATTACHMENTS : owns
```

```mermaid
erDiagram
    PROGRAM_DAY_TEMPLATES ||--o{ PROGRAM_CHOICE_GROUPS : choices
    PROGRAM_CHOICE_GROUPS ||--o{ PROGRAM_CHOICE_OPTIONS : options
    PROGRAM_DAY_TEMPLATES ||--o{ PROGRAM_DAY_STEPS : steps
    PROGRAM_CHOICE_OPTIONS o|--o{ PROGRAM_DAY_STEPS : selects
    PROGRAM_DAY_STEPS ||--o{ PROGRAM_STEP_ITEMS : items
    ROUTINE_ITEMS ||--o{ PROGRAM_STEP_ITEMS : master
    PROGRAM_WEEKS ||--o{ PROGRAM_WEEK_ITEM_PRESCRIPTIONS : weekly
    PROGRAM_STEP_ITEMS ||--o{ PROGRAM_WEEK_ITEM_PRESCRIPTIONS : overrides
```

### ルーティン・日付付き実行

```mermaid
erDiagram
    USERS ||--o{ ROUTINES : owns
    USERS ||--o{ ROUTINE_ITEMS : owns
    LIFE_AREAS o|--o{ ROUTINES : classifies
    LIFE_AREAS o|--o{ ROUTINE_ITEMS : classifies
    ROUTINES ||--o{ ROUTINE_STEPS : template
    ROUTINE_ITEMS ||--o{ ROUTINE_STEPS : master
    USERS ||--o{ ROUTINE_PLANS : owns
    LIFE_AREAS o|--o{ ROUTINE_PLANS : classifies
    ROUTINES o|--o{ ROUTINE_PLANS : source
    PROGRAM_VERSIONS o|--o{ ROUTINE_PLANS : source
    PROGRAM_WEEKS o|--o{ ROUTINE_PLANS : week
    PROGRAM_DAY_TEMPLATES o|--o{ ROUTINE_PLANS : day
    PROGRAM_CHOICE_OPTIONS o|--o{ ROUTINE_PLANS : selection
    ROUTINE_PLANS ||--o{ ROUTINE_PLAN_STEPS : snapshot
    ROUTINE_ITEMS ||--o{ ROUTINE_PLAN_STEPS : master
    PROGRAM_STEP_ITEMS o|--o{ ROUTINE_PLAN_STEPS : source
```

```mermaid
erDiagram
    ROUTINE_PLANS ||--o{ ROUTINE_SESSIONS : runs
    USERS ||--o{ ROUTINE_SESSIONS : owns
    USERS ||--o{ ACTIVITY_LOGS : owns
    ROUTINE_SESSIONS ||--o{ ROUTINE_SESSION_STEPS : snapshot
    ROUTINE_ITEMS o|--o{ ROUTINE_SESSION_STEPS : reference
    ROUTINE_SESSION_STEPS ||--o{ ROUTINE_BLOCK_LOGS : actuals
    VIDEOS o|--o{ ROUTINE_STEPS : video
    VIDEOS o|--o{ ROUTINE_PLAN_STEPS : video
    VIDEOS o|--o{ ROUTINE_SESSION_STEPS : video
```

ActivityLog の subject_type / subject_id は実績のイベント参照（RoutineSession等）であり物理FKではない。unique(subject) はなく user/時刻、user/event/時刻のindex。

### 今日の作戦・推奨（既存の記録とルール）

```mermaid
erDiagram
    USERS ||--o{ DAILY_CHECKINS : records
    USERS ||--o{ SYMPTOM_OBSERVATIONS : records
    USERS ||--o{ DAILY_RESOURCE_STATES : computes
    RULE_DEFINITIONS ||--o{ RULE_EVALUATIONS : evaluates
    RULE_EVALUATIONS o|--o{ RECOMMENDATIONS : produces
    RECOMMENDATIONS ||--o{ RECOMMENDATION_OPTIONS : choices
    RECOMMENDATIONS ||--o| RECOMMENDATION_DECISIONS : decides
    RECOMMENDATION_OPTIONS o|--o{ RECOMMENDATION_DECISIONS : selected
    RECOMMENDATION_DECISIONS o|--o{ OUTCOME_EVALUATIONS : evaluated
    ROUTINE_SESSIONS o|--o{ OUTCOME_EVALUATIONS : outcome
```

GetTodayOpsQuery は DailyCheckin、Recommendation（options/decision）、program plan context、最近のSymptomObservation（最大20）、NutritionTargetProfile/NutritionGoal・当日食事を取得。Today の正本テーブルはないが、日次コンディションと推薦・選択の正本はそれぞれ存在する。ADR-0011 を維持し、課題Statusに身体状態やRecommendationを混ぜない。

### ヨユウ・キオク

```mermaid
erDiagram
    USERS ||--o{ YOYU_TASKS : owns
    USERS ||--o{ YOYU_FOCUS_ITEMS : owns
    USERS ||--o{ YOYU_CALENDAR_EVENTS : owns
    USERS ||--o{ YOYU_BRIEFINGS : owns
    USERS ||--o{ MEMORIES : owns
    USERS ||--o{ KIOKU_ACTION_EXPORTS : owns
    MEMORIES ||--o{ KIOKU_ACTION_EXPORTS : source
```

Memory（app/Domain/Kioku/Models/Memory）のテーブルは memories。KiokuActionExport.target_id は汎用参照で、YoyuTask や Clear Dawn の Goal への DB FK はない。Focus から作業への変換は ConvertFocusItemToTaskService の別経路。Google Calendar イベントは外部 ID で同期される。

## 6. マイグレーション、外部キー、制約

| マイグレーション（database/migrations） | 確認した制約・属性 |
|---|---|
| 2026_07_03_000001_create_life_areas_table | ULID、user FK、name/color/sort/is_active、soft delete |
| 2026_07_16_100001_create_goal_tables | user FK、parent_goal_id/matrix_cell_id nullable・nullOnDelete、Goal soft delete、GoalMetric unique(goal_id,metric_id)、metric restrict、目標値 decimal(10,2)、変更ログ JSON |
| 2026_07_16_100002_create_program_tables | 13テーブル（Program本体を含む）。プログラムは user FK、任意 goal FK nullOnDelete、soft delete。版配下は cascade、種目・metric は restrict、choice_option は nullOnDelete。unique(program_id,version_number)、unique(version_id,week_number)、unique(version_id,code)、unique(week_id,step_item_id)、unique(version_id,key)、unique(version_id,metric_id)（列名は実際には program_ 等の接頭辞つき）。名前の unique と active 版の単独 unique はない |
| 2026_07_09_000000_rebuild_routine_system_preserving_matrix | 7/8 の初期定義を置き換えた実効構造。RoutineItem/Routine/Plan に user、任意領域。RoutineItem/Routine は soft delete。RoutineStep/PlanStep は master restrict、動画 nullable、親 cascade、target_load/target_amount decimal(8,2)。Session は Plan restrict、SessionStep の master/video は nullable、ブロック unique(session_step_id,block_number) |
| 2026_07_09_000001_add_title_and_default_video_to_routine_tables | step のタイトル、種目の既定動画 |
| 2026_07_17_100001_add_program_refs_to_routine_tables | Plan に版・週・DAY・choice と生成元、PlanStep に program_step_item・required・kind 等の参照 |
| 2026_07_18_100001_add_unique_program_plan_per_day_to_routine_plans | unique(user_id,program_version_id,scheduled_on)。同じ Program の異なる版を横断した unique ではない |
| 2026_07_28_100001_add_note_to_routine_session_steps | セッション手順の note スナップショット |
| 2026_07_10_152220_create_yoyu_tasks_table | user、title、status default planned、estimate_minutes 非NULL・既定30・unsigned small、due/planned date・priority・category nullable、親課題等なし |
| 2026_07_11_200002_create_yoyu_calendar_events_table 等 | 外部予定の同期 ID、時刻/終日の日付、connector/calendar/event の unique |
| 2026_07_17_100002_create_condition_and_nutrition_profile_tables | DailyCheckin unique(user_id,checked_on)、DailyResourceState unique(user_id,state_on,resource_key)、SymptomObservation日付、NutritionTargetProfile任意版/phase |
| 2026_07_17_100003_create_rule_and_recommendation_tables | rule/evaluation/recommendation/options/decision/outcome。decision unique(recommendation_id)、option/結果のsession FKはnullable |
| 2026_07_03_000005_create_activity_logs_table | subject_type/subject_id/occurred_at、user/event/時刻のindex。subjectのunique/FKなし |
| 2026_07_29_140000_create_kioku_action_exports_table | unique(user_id,memory_id,target)、target_id はターゲット別の文字列参照 |

ProgramDayTemplate の Eloquent choiceGroup は hasOne だが、DBの program_choice_groups.program_day_template_id に unique はない。図は DB FK が許す多重度。別の版に属する週と処方を結ぶ等の関係の整合は、個々のFKだけで保証されるとは限らない。

プログラム処方は sets/reps、amount_value decimal(8,2)、amount_unit、fixed_load decimal(8,2)、load_unit、percent_of_reference decimal(6,4)、rpe_target decimal(3,1) 等。週別処方は fixed_load/percent/sets/reps/rpe/is_test/intent/note 等を持つが、単位列そのものはない。コード enum と実 DB制約が同一とは限らない。

## 7. データ生成から実行まで

```mermaid
flowchart TD
    P["ProgramVersion・週・DAY"] --> G["日次生成 Service"]
    R["Routine・Step"] --> C["手動 Plan 作成"]
    M["RoutineItem"] --> G
    M --> C
    G --> PL["RoutinePlan・Step"]
    C --> PL
    PL --> S["RoutineSession・Step"]
    S --> L["RoutineBlockLog"]
    PL --> T["今日の表示"]
    S --> T
    L --> H["実績・履歴"]
```

- 改版の現行 main の ReviseProgramVersionService は DB transaction で active 版を superseded にし、新版にフェーズ・週（開始日を再計算）・DAY・選択肢・手順・処方・制約・指標をコピーする。旧版は残す。既存Planの版参照を更新する処理ではない。ProgramVersionReviseTest は copy-on-write、期間検証、週日付、他ユーザー拒否を含む。
- 生成は active Program、active Version、日付・割り当て方式を読み取って処方を実行日に解決する。既存同版/同日の Plan を再利用する。別版との重複を防ぐ仕組みではない。
- StartRoutineSessionService は Plan から種目名・動画・処方・note を複製する。実績の名前・目標値を後日のマスタ変更で書き換える設計ではない。例外として開始済み・pendingの動画追加同期は既存RoutineSessionTestに明記されている。ただし RoutineSessionStepResource の routine_item が現在の種目関連を返し、Sessions/Show.vue がその計測方式を参照するため、計測種別まで完全に固定されたスナップショットとは言えない。
- CompleteRoutineSessionService は完了と activity log 記録を扱う。テストは連続操作での重複抑制等をカバーするが、並行完了をここで実証していない。
- GetTodayQuery は指定日の Plan を全件取得する条件で、archived を除外していない。過去の記録と当日の実行対象は将来的に分ける必要がある。

## 8. ヨユウ・キオクの境界の実態

YoyuTask は HomeController が主にタイトル・見積時間・状態を作成/更新し、削除は物理削除。YoyuTaskListQuery は open 上限200、done 50、チャット用30等の限定取得。BriefingContextBuilder は未完了の作業をまとめて扱うため、指定日の予定だけを合計する機能と等価ではない。Google 予定は時刻（UTC）または終日日付（終了日排他）の別正本。Focus 変換は対象が存在する場合に再利用する。

MemoryActionExportService は現在、sendToYoyu を DB transaction で Task + Export 作成し、unique 競合時に既存出力を取り直す。送信時の既定見積30等は既存のヨユウ仕様。sendToClearDawn は記憶の文脈登録であり、Goal/Issue/Program を自動作成しない。feature flag・sensitive・owner 確認がある。MemoryExportTest は同一出力の再利用、他ユーザー、機能制御などを確認。課題の納期・未着手・完了をキオクが独自に判定する実装はない。

## 9. 未確認・検証

- main の JavaScript 全テストを実行：246成功、1テストファイル起動失敗（node_modules の clsx が見つからない）。失敗は依存未導入によるもので、画面機能の不具合とは断定しない。
- PHP CLI / Composer 実行環境がなく、PHP テスト・実際の rollback/DB 並行性・本番レコードを確認していない。
- PR の追加レビュー、該当 JS テスト実測は [別紙](2026-12-11-plan-import-pr-review.md)。ブラウザ/端末の描画は未実測。
- ここに存在しない課題管理、取り込み履歴、版横断の実行枠は提案であり、現行機能として扱わない。
