<!-- AGENT-PREAMBLE:START -->
<!--
  この節は CLAUDE.md と AGENTS.md で同一内容を保つこと。
  CI（.github/workflows/ci.yml の docs ジョブ）が両者の一致を検査する。
  編集する場合は必ず両方を同時に更新する。
-->

# Clear Dawn — プロジェクト固有の優先順位

- **プロダクト仕様・データ設計・画面仕様の正は `docs/` とする**
- Laravel Boost のガイドライン（下記）と `docs/` が矛盾する場合は **`docs/` を優先**する
- 仕様と実装が乖離したら、実装前に `docs/` を先に更新する

## 開発ルールの正は `.cursor/rules/`

コーディング規約・品質基準・禁止事項の**正は `.cursor/rules/*.mdc`** とする。
Cursor では `alwaysApply: true` により自動適用される。**Claude Code / Codex 等で作業する場合は、
着手前に該当するルールを明示的に読むこと。**

Laravel Boost のガイドライン（下記）と `.cursor/rules/` が矛盾する場合は **`.cursor/rules/` を優先**する。

### 常時適用ルール（全タスク共通）

| ファイル | 内容 |
| --- | --- |
| [@.cursor/rules/global-workflow.mdc](.cursor/rules/global-workflow.mdc) | 差分最小・スコープ限定・仕様変更禁止 |
| [@.cursor/rules/architecture-layers.mdc](.cursor/rules/architecture-layers.mdc) | Controller / Query / Service / Policy / FormRequest / Resource の責務 |
| [@.cursor/rules/implementation-gates.mdc](.cursor/rules/implementation-gates.mdc) | 実装前後の品質ゲート |
| [@.cursor/rules/static-analysis-zero.mdc](.cursor/rules/static-analysis-zero.mdc) | 静的解析エラーゼロ方針（型宣言必須・`any` 禁止） |
| [@.cursor/rules/code-context-awareness.mdc](.cursor/rules/code-context-awareness.mdc) | データ構成・処理規模への考慮 |
| [@.cursor/rules/project-specific.mdc](.cursor/rules/project-specific.mdc) | Clear Dawn 固有の環境・運用ルール |
| [@.cursor/rules/completion-workflow.mdc](.cursor/rules/completion-workflow.mdc) | 完了時のセルフレビュー・Git 操作・報告 |
| [@.cursor/rules/report-output-format.mdc](.cursor/rules/report-output-format.mdc) | 報告・レポートの出力フォーマット |

### 領域別ルール

| ファイル | 適用場面 |
| --- | --- |
| [@.cursor/rules/sql-memory-performance.mdc](.cursor/rules/sql-memory-performance.mdc) | DB / クエリ / マイグレーションを触るとき |
| [@.cursor/rules/test-quality-standards.mdc](.cursor/rules/test-quality-standards.mdc) | テストを書く・直すとき |
| [@.cursor/rules/http-safety.mdc](.cursor/rules/http-safety.mdc) | 外部 HTTP を伴うコード・テスト |
| [@.cursor/rules/design-consistency.mdc](.cursor/rules/design-consistency.mdc) | UI / Tailwind を触るとき |
| [@.cursor/rules/text-change-checklist.mdc](.cursor/rules/text-change-checklist.mdc) | 文言変更タスク |
| [@.cursor/rules/task-skill-routing.mdc](.cursor/rules/task-skill-routing.mdc) | タスク種別 → スキルの対応表 |

## スキルの配置

| 分類 | 正の場所 | 扱い |
| --- | --- | --- |
| Boost 生成スキル（7件） | `.claude/skills/` `.cursor/skills/` | **手編集禁止**。`php artisan boost:update` が再生成する |
| Cloud デプロイスキル | `.ai/skills/deploying-laravel-cloud/` | 両者から symlink |
| 手書きワークフロースキル（8件） | **`.cursor/skills/`** | `.claude/skills/` から symlink。正は `.cursor/` 側 |

手書きワークフロースキル: `bugfix` / `incident` / `perf-review` / `review-only` / `spec` /
`test-design-review` / `vue-sfc-patterns` / `implement-with-engineering-judgment`（共通概念は `_shared/analysis-concepts.md`）。

**実装・修正・構造変更・セルフレビューでは `implement-with-engineering-judgment` を必ず使う**
（既存の設計意図と共通部品を先に調べ、ベタ書きを避け、件数・並行性・認可・検証を根拠で確かめる）。

詳細は [`docs/dev/laravel-boost.md`](docs/dev/laravel-boost.md) と
[`.cursor/skills/README.md`](.cursor/skills/README.md)。

## 進行中の是正作業

本番リリース前監査（2026-07-26）の指摘と対応状況は
[`docs/audit/remediation-roadmap.md`](docs/audit/remediation-roadmap.md) を参照。
関連箇所を触る際は、既知の指摘と重複していないか先に確認すること。

<!-- AGENT-PREAMBLE:END -->

---

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to ensure the best experience when building Laravel applications.

## Foundational Context

This application is a Laravel application and its main Laravel ecosystems package & versions are below. You are an expert with them all. Ensure you abide by these specific packages & versions.

- php - 8.4
- inertiajs/inertia-laravel (INERTIA_LARAVEL) - v3
- laravel/fortify (FORTIFY) - v1
- laravel/framework (LARAVEL) - v13
- laravel/prompts (PROMPTS) - v0
- laravel/socialite (SOCIALITE) - v5
- laravel/wayfinder (WAYFINDER) - v0
- larastan/larastan (LARASTAN) - v3
- laravel/boost (BOOST) - v2
- laravel/mcp (MCP) - v0
- laravel/pail (PAIL) - v1
- laravel/pint (PINT) - v1
- laravel/sail (SAIL) - v1
- phpunit/phpunit (PHPUNIT) - v12
- @inertiajs/vue3 (INERTIA_VUE) - v3
- tailwindcss (TAILWINDCSS) - v4
- vue (VUE) - v3
- @laravel/vite-plugin-wayfinder (WAYFINDER_VITE) - v0
- eslint (ESLINT) - v9
- prettier (PRETTIER) - v3

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `npm run build`, `npm run dev`, or `composer run dev`. Ask them.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

## Replies

- Be concise in your explanations - focus on what's important rather than explaining obvious details.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Always use `search-docs` before making code changes. Do not skip this step. It returns version-specific docs based on installed packages automatically.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Every change must be programmatically tested. Write a new test or update an existing test, then run the affected tests to make sure they pass.
- Run the minimum number of tests needed to ensure code quality and speed. Use `php artisan test --compact` with a specific filename or filter.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

## Vite Error

- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/actions/` (controllers) or `@/routes/` (named routes).

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This application uses PHPUnit for testing. All tests must be written as PHPUnit classes. Use `php artisan make:test --phpunit {name}` to create a new test.
- If you see a test using "Pest", convert it to PHPUnit.
- Every time a test has been updated, run that singular test.
- When the tests relating to your feature are passing, ask the user if they would like to also run the entire test suite to make sure everything is still passing.
- Tests should cover all happy paths, failure paths, and edge cases.
- You must not remove any tests or test files from the tests directory without approval. These are not temporary or helper files; these are core to the application.

## Running Tests

- Run the minimal number of tests, using an appropriate filter, before finalizing.
- To run all tests: `php artisan test --compact`.
- To run all tests in a file: `php artisan test --compact tests/Feature/ExampleTest.php`.
- To filter on a particular test name: `php artisan test --compact --filter=testName` (recommended after making a change to a related file).

=== inertia-vue/core rules ===

# Inertia + Vue

Vue components must have a single root element.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

</laravel-boost-guidelines>
