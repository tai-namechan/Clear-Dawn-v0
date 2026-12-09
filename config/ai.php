<?php

return [
    'provider' => env('AI_PROVIDER', 'anthropic'),

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com/v1'),
        'version' => env('ANTHROPIC_VERSION', '2023-06-01'),
    ],

    // モデルを差し替えたら pricing にも必ず対応行を足すこと。
    // 未登録のまま使うと default レートへフォールバックし、
    // 月次上限が実際の金額とずれる（AiCostCalculator が警告ログを出す）。
    'models' => [
        'cheap' => env('AI_MODEL_CHEAP', 'claude-haiku-5-5'),
        'strong' => env('AI_MODEL_STRONG', 'claude-sonnet-5-5'),
    ],

    // モデルごとに Messages API へ追加で送る値（AiGateway が body に合わせる）。
    // Claude 5.5 世代は送らないと思考（thinking）が既定でオンになり、思考の分も
    // max_tokens と料金に数えられる。今の用途はどれも短い出力なので、思考を止めて
    // 4.x 世代と同じ動き・費用にする。
    //   - Haiku 5.5: {type: disabled}（effort は既定の medium のまま。xhigh/max だと 400）
    //   - Sonnet 5.5: disabled は 400 になるため {type: between_tools}（思考しない設定。effort high 以下）
    // 出典: Claude API の移行ガイド（Haiku 5.5 / Sonnet 5.5、2026-12-09 確認）。
    // 5.5 世代は同じ文章でもトークンが約3割多いため、各呼び出しの maxTokens は
    // 4.x 世代で決めた値の約1.4倍にしてある（出力が途中で切れないように）。
    'request_options' => [
        'claude-haiku-5-5' => ['thinking' => ['type' => 'disabled']],
        'claude-sonnet-5-5' => ['thinking' => ['type' => 'between_tools']],
    ],

    'pricing' => [
        // USD per 1M tokens (approximate; used for usage logs).
        // Keys must match the model ID sent to the API / stored in ai_usage_logs.
        // Alias IDs (without date suffix) are included so AI_MODEL_* env values resolve correctly.
        // Claude の単価の出典: https://platform.claude.com/docs/en/about-claude/pricing（2026-12-09 確認）。
        // Haiku 5.5 は入力が 100K トークンを超えると高い単価になる（long_context）。
        'claude-haiku-5-5' => [
            'input' => 0.10,
            'output' => 0.50,
            'long_context' => ['above_input_tokens' => 100_000, 'input' => 0.50, 'output' => 2.50],
        ],
        'claude-sonnet-5-5' => ['input' => 2.0, 'output' => 10.0],
        // Sonnet 5 は $2/$10 が正式な単価（9/1 に予定されていた $3/$15 への値上げは取りやめ）。
        'claude-sonnet-5' => ['input' => 2.0, 'output' => 10.0],
        'claude-haiku-4-5' => ['input' => 1.0, 'output' => 5.0],
        'claude-haiku-4-5-20251001' => ['input' => 1.0, 'output' => 5.0],
        'claude-sonnet-4-6' => ['input' => 3.0, 'output' => 15.0],
        // OpenAI transcription (kioku.transcription): audio input $1.25/1M,
        // text output $5/1M (~$0.003 per audio minute). Applies to both the
        // alias and the 2025-12-15 snapshot. Source:
        // https://developers.openai.com/api/docs/models/gpt-4o-mini-transcribe
        // (checked 2026-07-14). These rates settle actual_usd; the ledger
        // reservation stays intentionally higher via the gateway's
        // conservative token estimate.
        // OpenAI GPT-Transcribe (kioku.transcription の既定): 音声1分あたり $0.0045。
        // 出典: https://developers.openai.com/api/docs/models/gpt-transcribe（2026-12-09 確認）。
        // トークン単価ではなく音声の長さで課金する（per_audio_minute）。
        'gpt-transcribe' => ['per_audio_minute' => 0.0045],
        // 旧モデル（OpenAI では Deprecated。停止日は未発表）。KIOKU_TRANSCRIPTION_MODEL で戻せるよう残す。
        'gpt-4o-mini-transcribe' => ['input' => 1.25, 'output' => 5.0],
        'gpt-4o-mini-transcribe-2025-12-15' => ['input' => 1.25, 'output' => 5.0],
        // OpenAI embeddings (kioku.embedding). Source checked 2026-07-29:
        // text-embedding-3-small ~$0.02 / 1M input tokens.
        'text-embedding-3-small' => ['input' => 0.02, 'output' => 0.0],
        'default' => ['input' => 3.0, 'output' => 15.0],
    ],

    // サーバー側ツールの利用料（トークン代とは別に1回ごとにかかる）。USD。
    // Web 検索: 1,000 回で $10。回数は応答の usage.server_tool_use.web_search_requests（失敗した検索は課金されない）。
    'tool_pricing' => [
        'web_search_per_request' => '0.01',
    ],

    'limits' => [
        // Stored/compared as decimal strings via AiMoney; cast kept for env parsing.
        'monthly_usd_per_user' => env('AI_MONTHLY_USD_PER_USER', '10'),
    ],

    'timeout' => (int) env('AI_HTTP_TIMEOUT', 60),
    'connect_timeout' => (int) env('AI_HTTP_CONNECT_TIMEOUT', 10),

    'warnings' => [
        'usage_ratio' => '0.80',
    ],
];
