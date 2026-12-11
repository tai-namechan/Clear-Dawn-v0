# 計画・課題のJSON/CSV入出力共通設計（提案）

状態：提案。2026-12-11。V1の現行契約は [plan-import.md](plan-import.md)、実装状況は [#242レビュー](../audit/2026-12-11-plan-import-pr-review.md)。以下の新形式・HTTP・DBは未実装。AIはファイルを作る補助であり登録先の権限や推測で値を埋める裁量を持たない。

## 1. 現行 V1 の契約を保つ

| 項目 | main の仕様 / #242 実装 |
|---|---|
| 識別 | `format: "clear-dawn-plan"`、`version: 1`。UTF-8 JSON。貼り付け/ファイル |
| 計画 | program.name必須（purpose/design_philosophy任意）、schedule.starts_on/ends_on、items、phases、weeks、days、任意 week_prescriptions/constraints |
| 種目 | items.key はファイル内識別、name/category/tracking。days[].steps[].items[].item は key、ref は処方単位のファイル内識別。既存のULIDや安定外部識別とは異なる |
| 処方 | 固定曜日/sequential/fallback、choice/option、sets/reps/amount/load/percent/reference/tempo/cues等。週別はfixed_load/load_unit/percent/sets/reps/rpe/is_test/intent/note |
| 制限 | 約1MiB（ファイルKB上限、貼付strのmaxは文字数で差がある）、JSON depth64、52週、30DAY、40step/DAY、30item/step、500種目、3000週別処方、返却エラー50件 |
| 結果 | 新Program または同名Programの新Versionを作成。旧版破棄ではない。V1は差分更新、CSV、Goal紐付け、外部キー、エクスポート、永続receiptなし |
| HTTP（#242） | GET /programs/import?token、POST /programs/import/preview、POST /programs/import。FormRequestとService、キャッシュtoken30分、プレビュー/保存で再照合 |

互換ルール：正しいV1ファイルは今後もV1 decoderで読み取れる。安全性のため不正/曖昧な意味のデータはプレビューで止め、理由・該当箇所・修正方法を説明。既存V1で黙って無視された未知項目は警告し、未知値を保存しない旨の明示確認が必要（必須領域の意味が壊れる場合は止める）。既存V1をV2の意味へ勝手に変換しない。すでに登録済みのデータは再登録しない。

## 2. 共通化範囲（入力境界だけを共有）

```mermaid
flowchart TD
    F["JSON / CSV"] --> D["形式・版判定 / Decoder"]
    D --> V["型付き ImportDocument"]
    V --> P["業務別 Resolver / Preview"]
    P --> C["利用者確認"]
    C --> X["再検証 / 冪等性 / Tx"]
    X --> I["IssueImportService"]
    X --> B["ProgramImportService"]
    I --> R["業務正本 + receipt"]
    B --> R
```

- Transport: file/貼付の読み取り、UTF-8/バイト上限、CSV行番号/JSON path、フォーマット選択と対応version。JSON/CSVを業務モデルへmass assignmentしない。
- Internal representation: 共通 envelope（kind/version/source namespace/request metadata）と業務別 DTO（IssueChangeSet、ProgramPlanDefinition 等）。同じIssueのJSONとCSVは同じDTOへ正規化する。Program と Issue は同じ巨大DTOにしない。
- Domain service: 課題作成・修正・親子/関連、Program版の登録・種目選択・有効日、各機能の共通更新Serviceを呼ぶ。手入力と取込で制約/履歴を二重実装しない。
- Import orchestration: 下書き、preview token、期限、canonical hash、receipt、権限、atomic commit、監査、エラー表示を共通化。kindごとにdecoder/validator/planner/commit adapterを登録する。単一 Record table で業務データを管理しない。
- 将来 GoalやRoutineの取込は個別schemaとhandlerを追加。CSVは表形式で自然な領域のみ。階層・週処方のProgramを無理に1CSVへ平坦化しない。

## 3. 新規フォーマット（提案）

| 形式 | version | 対象・操作 |
|---|---:|---|
| clear-dawn-plan | 1 | 既存JSON、従来の全体計画取込 |
| clear-dawn-plan | 2 | JSONのみ、stable external ID、explicit create/new_version、対象revision、有効日、構造化処方。詳細schemaはV2着手時に確定 |
| clear-dawn-issues | 1 | JSON/CSV。課題新規・差分更新・明示アーカイブ/復元 |
| clear-dawn-issue-work | 1（将来） | 日次作業意図/実績は課題と別ファイル。各々のIDと日付、状態、実測。予定時刻は持たない |
| yoyu-time-blocks | 1（将来・別設計） | ヨユウ専用の時間枠。時刻/TZ/カテゴリ/明示参照。Clear Dawnの課題・プログラム取込から時間枠を自動作成しない |

コメント/変更履歴の復元用入出力、プログラムCSV（複数関連表）等は後続の別フォーマット・別ADR。課題CSV初版で任意の実績を一緒に作らない。

### 3.1 課題JSONサンプル

架空のデータ。新規外部 namespace はユーザーが選択/確認。値の未指定を遵守する。

```json
{
  "format": "clear-dawn-issues",
  "version": 1,
  "namespace": "example-plan",
  "issues": [
    {
      "op": "create",
      "external_key": "research",
      "title": "技術資料の整理",
      "status": "継続"
    },
    {
      "op": "create",
      "external_key": "network-a",
      "parent_external_key": "research",
      "title": "通信経路を図にする",
      "status": "未着手"
    },
    {
      "op": "update",
      "external_key": "previous-entry",
      "expected_revision": 3,
      "patch": {
        "status": "確認待ち",
        "due_on": null
      }
    }
  ]
}
```

新規title/status必須、他は未指定ならNULL。更新patchのキー不在は変更なし、指定nullは nullable列を明示解除（due_on を解除する例）。title/statusはnull不可。空文字をnullへ勝手に変換しない。親、カテゴリー（life_area_id）、目標解除も明示null。配列・関連リストは全置換ではなく仕様化したadd/remove。op は create/update/archive/restore のみ（hard deleteなし）。同一キーへの重複操作は拒否する。

既存課題に紐付けるためには external_key（namespace内で永続）または export時のissue_idを明示。internal idとexternal keyを両方送るなら同一対象のみ。表示キー(issue_key)は検索・表示用、既存キーを使った紐付けは本人が候補を選択して external mappingを作る操作。タイトルでupdateしない。別ユーザーIDは一律に使用不可。新規にinternal IDを指定して作る機能なし。parent/local参照はファイル順に依存せず解決し、全体グラフの検証をしてからTx。

フィールド一覧（初版）：title, description, status, parent_id または parent_external_key, life_area_id, goal_id, starts_on, due_on, priority, estimate_minutes、archive状態はop経由。unknown keyはJSONパスで拒否。状態の日本語8値と固定ASCIIは1対1。期日・優先度・見積の補完なし。日付ISO YYYY-MM-DD（正しい暦日）、時分は整数。exact nullと0を区別。

### 3.2 課題CSVサンプルと欠損ルール

CSVはUTF-8（BOM許可）、カンマ、標準の二重引用符、ヘッダ必須。改行・カンマを含む文字列は引用符で囲む。複数行文字列を物理行数ではなくレコード単位で扱う。format/version/namespaceは全行同一（混在拒否）。JSONと同じDTOへ変換する。

```csv
format,version,namespace,op,external_key,expected_revision,title,status,parent_external_key,due_on,clear_fields
clear-dawn-issues,1,example-plan,create,research,,技術資料の整理,継続,,,
clear-dawn-issues,1,example-plan,create,network-a,,通信経路を図にする,未着手,research,,
clear-dawn-issues,1,example-plan,update,previous-entry,3,,確認待ち,,,due_on
```

- 列無し／空セル：未指定（createはnullable field NULL、updateは保持）。値のあるセル：セット。明示削除は clear_fields に nullable field名を列挙（複数なら due_on|priority 等の規定separator）。同一fieldに非空値とclearの両方指定は拒否。
- 空文字は保存する意味がない任意テキストでは明示clearを利用。0を空セルにしない。CSVで空文字を有意値にする必要が生じれば別版で扱う。null文字列をmagic valueにしない。
- ヘッダ重複、未知列、列数不一致、同一namespace混在、フィールド以外のclear名はエラー。CSVはJSONと異なり添付文書やネスト配列を入れない。
- 現行V1のProgramはJSONのみのまま。ユーザーに形式別テンプレートとAI向け説明を提供し、必須でない属性をAIに作らせない。

## 4. 取り込み処理契約

```mermaid
sequenceDiagram
    participant U as 利用者
    participant P as Preview
    participant D as DB
    participant C as Commit
    U->>P: ファイル
    P->>D: Owner scopeで候補取得
    P-->>U: 差分・候補・token
    U->>C: token・選択・request ID
    C->>D: ロック・revision照合
    alt 選択時と状態が同じ
        C->>D: 業務更新とreceiptを同一Tx
        C-->>U: 結果ID
    else 競合・不正
        C-->>U: 再preview・書込なし
    end
```

1. Upload/貼付はformat/versionを判定、元内容を正規化し型/長さ/数値/Enum/参照をチェック。新規は最終属性、更新は現行値とpatchを合成した結果で検証。
2. Previewは意図（create/update/version/archive）、対象ID、expected revision、所有者、候補全件、関連集合/同名候補の fingerprint、選択、単位、何が増減するかを提示。ユーザーの選択を変更したらpreviewを再計算。未確認候補があればcommit不可。プログラムは旧版・未来Planの置換件数と保護対象も表示。
3. 下書きはユーザー＋ランダムtoken、30分TTLを採用候補。未確定の候補・raw内容をURLやログに出さない。commitはサーバー保存した解決済み DTO/hash を使用、クライアントから再送された別payloadを信用しない。preview targetのID/版/関連の変更を検知（timestampだけで不十分ならrevision/hash）。同名候補追加も集合比較。
4. Request ID（クライアント作成しリトライ時再利用）と user/kindのunique。commitは receiptの有無を最初に確認。成功済み同hash/同操作なら同じ結果ID、異なるhashなら409。初回時はuser/namespace/Programなど必要なロックを一定順序で取得し、他の画面更新と同じロック規約を使う（種目名の追加や変更を含む全write経路で候補集合のphantomを防ぐ）。その後再検証して、DBのuniqueにも依存して二重作成を防止。fresh ID同一内容は重複候補を提示（ファイルhashは警告、永続external keyと操作が更新対象を定める）。明示複製は別request・別ID。
5. Atomic transaction：一つの利用者確認内のdomain writes、関連参照、変更履歴、成功receiptを同一Tx。異常時はすべて戻す。Tx中にAI/HTTP/メールを呼ばない。別接続での競合、unique例外、deadlock retryを試験。成功後token解放、レスポンス喪失後もreceiptで回復。Cacheによる重複抑制だけにしない。
6. DBロールバック後、失敗receiptは別記録として保存してもよいが成功扱いしない。履歴はkind/version/time/actor/request hash/件数/result ID/エラー概要（機微情報最小化）を保存。原文の長期保存は既定OFF、TTL/削除ルールは別途決定。UIで履歴・結果へ戻れる。完了後「再登録」ではなく既存結果を開ける。

## 5. 制限・安全設計

| 項目 | 提案 |
|---|---|
| ファイル | 対応MIMEを参考に内容を検証、圧縮ファイル非対応、1MiB bytes（upload/貼付同じ）、UTF-8、BOM処理。request parser/webserverのbody limitを整合 |
| JSON | 最大depth64、重複キー拒否、新版unknown拒否。非finite・小数精度・DB上限・列長・参照の全チェック。V1の制限は維持し実際の総ノード上限も定義 |
| CSV | 初期500レコード、列数64、1セル20,000文字の候補。headerとレコード数一致、全バイトと解析量を制限 |
| エラー | 最初の50件 + 総数/打ち切り表示（計算負荷も上限）、行/JSON path/理由/修正方法。例外の内部SQLや他人の存在を漏らさない |
| 認可 | 既存ログイン・メール確認/middleware/CSRF、Policy、user scope。import_id/related idの越権防止、準備・保存・履歴・exportすべて同じ。raw fileのuser_id/actorを拒否 |
| 制御 | ユーザー単位のpreview/commit throttling、batch単位のタイムアウト。巨大処理は非同期化を別判断。上限/件数と実行時間はfixtureで計測 |
| CSV formula injection | 入力値は文字列として扱い、式を実行しない。人が開くCSV exportは先頭の空白/制御文字を踏まえて =, +, -, @, TAB, CR/LF など危険な先頭を検出し、安全用の文字列エスケープを適用。引用符だけでは対策にならない |
| 往復 | JSONをlosslessな機械用正本exportとする。人間向け安全CSVは型/エスケープ情報の明示契約（例：危険値の前にアポストロフィ追加した対象列名を escaped_fields に記録、原文のアポストロフィは誤って剥がさない）をschemaで確定し、信頼せず再検証。実機で検証するまではCSVをlosslessとは宣言しない |

安全CSV往復の具体案：追加ヘッダ `csv_escape`（全行 `apostrophe-v1`）と `escaped_fields`（列名を `|` 区切り）を既知項目として定義する。exportは危険な文字列セルの**先頭に**アポストロフィを1字追加し、対象列を記録してからCSV quotingする。importは規定版・許可列・引用符・先頭の付加文字・除去後の危険文字条件を検証した上で1字だけ戻す。危険でない原文のアポストロフィには手を加えない。escape情報を業務patchに渡さない。外部ソフトによる編集でメタデータが不整合になった場合はエラーにしてJSONや元データからの再出力を案内する。あくまで実機検証前の採用案であり、全表計算製品で安全との保証ではない。

CSVのquote/escape/先頭制御の組合せ、=HYPERLINK(...) 等の危険値、元から先頭アポストロフィを持つ値で試験。HTML描画はVueの通常エスケープを利用、raw HTML表示/自動URLアクセスなし。権限・入力妥当性はAIではなくサーバーで判断。

## 6. エクスポートと後方互換

- 課題 export は利用者の検索条件/選択に従いowner scopeで出力。内部id/表示キー/external mapping/revision/8状態/NULLを持つ機械用JSON。親が未選択なら親外部参照を保持し、再取込時に親なしへ勝手に変更しない。同一アカウント回復と異なるアカウントへのコピーは操作を区別（権限ある明示コピーではID再割当）。
- 同一アカウントの編集用exportは update + issue_id + expected_revision を含むpatch形式を候補とし、既存外部キーがある場合も併記して一致検証する。NULLはJSONではnull、CSVではclear_fieldsにする。未変更のpatchはno-opで履歴・revisionを増やさない。exportを取り込んだら常に新規ではない。explicit create/update をpreviewで確定する。既存データを全消去してスナップショットへ置換する操作はしない。コメント履歴・実績の別exportは必要に応じて設計。
- 旧V1 fixture（既存 docs例と resources/plan-import/example.json）を回帰テストに固定。新しいAPI/decoderがV1を受け取れること、既存Goal連携・版・Sessionデータに変更がないこと。
- 共通importの追加は既存 #242 の入口を互換ルートとして維持。プログラムV2 schemaはR01〜R14の解決後に確定し、version1を破壊しない。
- CSV注意: スプレッドシート各製品の式解釈を実機確認する。出力仕様が確立するまで機械的復元はJSONを推奨。

## 7. 配置とテスト

既存レイヤリングを踏襲。ControllerはHTTP/Policy、FormRequestは境界入力、Queryは候補/一覧の読み取り、Serviceは業務/Tx、Resourceは表示。共通部品は app/Services/PlanningImport 等の候補、新機能でのみ具体化し、巨大Controller・validatorを丸ごと複製しない。日本語DocBlockで責務、引数・戻り値、副作用と失敗条件を記述する。JSON/CSV各fixtureが同一DTO結果になる、未知/参照不正/rollback/並行/receipt/権限/nullable/Unicode/CSV対策を受入とする。


## 連携時の入力境界（改訂）

Clear Dawnとヨユウは独立した入力先。共通の形式判定・preview等を共有しても、業務ハンドラ/権限/commitは別。1回の課題・プログラムimportで時間枠や記憶を暗黙作成しない。ヨユウ時間枠のファイル取込とID参照ルールは時間機能の段階で別schemaを確定し、キオクの既存取込は変更しない。カテゴリーの共通化も名前の一致ではなく同ownerの既存IDを選択する。未指定は未分類、Matrix項目を自動生成しない。
