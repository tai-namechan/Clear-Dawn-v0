<?php

namespace App\Http\Controllers\Kioku;

use App\Domain\Kioku\Capture\CaptureChannel;
use App\Domain\Kioku\Models\KiokuCaptureEvent;
use App\Domain\Kioku\Services\CaptureMemoryService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Kioku\StoreAudioFileImportRequest;
use App\Http\Requests\Kioku\StoreCaptureEventRequest;
use App\Http\Requests\Kioku\StoreManualCaptureRequest;
use App\Http\Requests\Kioku\StoreVoiceCaptureRequest;
use App\Http\Resources\Kioku\MemoryResource;
use Illuminate\Http\JsonResponse;

/**
 * 端末側の保存キュー（IndexedDB）から呼ばれる、記憶の保存の JSON API。
 * 画面遷移を伴う従来の保存と違い JSON を返すので、キューが裏で同期し、
 * client_capture_id で再送を同じ記憶にまとめられる。
 */
class CaptureController extends Controller
{
    /**
     * テキストの記憶を保存する（JSON。端末側のキューからの再送は client_capture_id で同じ記憶になる）。
     */
    public function manual(
        StoreManualCaptureRequest $request,
        CaptureMemoryService $service,
    ): JsonResponse {
        $result = $service->captureText(
            user: $request->user(),
            rawContent: (string) $request->validated('raw_content'),
            clientCaptureId: (string) $request->validated('client_capture_id'),
            capturedAt: $request->validated('captured_at'),
            sensitive: (bool) ($request->validated('sensitive') ?? false),
        );

        return response()->json([
            'memory' => (new MemoryResource($result['memory']))->resolve(),
            'created' => $result['created'],
        ], $result['created'] ? 201 : 200);
    }

    /**
     * 録音した音声を記憶として保存する。音声の原本が正で、文字起こしは後からジョブで行う。
     */
    public function voice(
        StoreVoiceCaptureRequest $request,
        CaptureMemoryService $service,
    ): JsonResponse {
        $result = $service->captureVoice(
            user: $request->user(),
            audio: $request->file('audio'),
            clientCaptureId: (string) $request->validated('client_capture_id'),
            durationMs: (int) $request->validated('duration_ms'),
            capturedAt: $request->validated('captured_at'),
            sensitive: (bool) ($request->validated('sensitive') ?? false),
        );

        return response()->json([
            'memory' => (new MemoryResource($result['memory']))->resolve(),
            'created' => $result['created'],
        ], $result['created'] ? 201 : 200);
    }

    /**
     * 音声ファイルの取り込みを記憶として保存する。
     */
    public function audioImport(
        StoreAudioFileImportRequest $request,
        CaptureMemoryService $service,
    ): JsonResponse {
        $audio = $request->file('audio');
        $detectedMime = (string) ($request->validated('server_detected_mime')
            ?? $audio->getMimeType()
            ?? 'application/octet-stream');

        $declaredDuration = $request->validated('duration_ms');

        $result = $service->captureVoice(
            user: $request->user(),
            audio: $audio,
            clientCaptureId: (string) $request->validated('client_capture_id'),
            durationMs: $declaredDuration !== null ? (int) $declaredDuration : null,
            capturedAt: $request->validated('captured_at'),
            sensitive: (bool) ($request->validated('sensitive') ?? false),
            channel: CaptureChannel::AudioFileImport,
            serverDetectedMime: $detectedMime,
        );

        return response()->json([
            'memory' => (new MemoryResource($result['memory']))->resolve(),
            'created' => $result['created'],
        ], $result['created'] ? 201 : 200);
    }

    /**
     * 記録画面の操作イベント（保存の開始・失敗など）を計測用に残す。
     */
    public function event(StoreCaptureEventRequest $request): JsonResponse
    {
        KiokuCaptureEvent::query()->create([
            'user_id' => $request->user()->id,
            ...$request->validated(),
        ]);

        return response()->json(['recorded' => true], 201);
    }
}
