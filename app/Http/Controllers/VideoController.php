<?php

namespace App\Http\Controllers;

use App\Enums\VideoStatus;
use App\Http\Requests\Videos\StoreVideoUploadUrlRequest;
use App\Http\Requests\Videos\UpdateVideoRequest;
use App\Http\Resources\VideoResource;
use App\Models\Video;
use App\Queries\GetVideosQuery;
use App\Services\CreateVideoUploadUrlService;
use App\Services\DeleteVideoService;
use App\Services\FinalizeVideoService;
use App\Services\RefreshVideoUploadUrlService;
use App\Services\UpdateVideoService;
use App\Services\VideoStorageClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 動画（フォーム確認用など）の一覧・アップロード・再生・編集・削除。
 *
 * 動画の本体はストレージへ直接アップロードし、サーバーは署名付き URL の発行と確定だけを行う。
 */
class VideoController extends Controller
{
    /**
     * 動画の一覧。JSON で求められたら一覧データを返し、それ以外は画面を表示する。
     */
    public function index(Request $request, GetVideosQuery $query): Response|JsonResponse
    {
        // JSON list for pickers (avoids Inertia asset-version 409)
        if ($request->wantsJson() && ! $request->headers->has('X-Inertia')) {
            $videos = Video::query()
                ->where('user_id', $request->user()->id)
                ->where('status', VideoStatus::Ready)
                ->orderByDesc('created_at')
                ->limit(100)
                ->get();

            return response()->json([
                'videos' => VideoResource::collection($videos)->resolve(),
            ]);
        }

        $videos = $query->handle($request->user());

        return Inertia::render('Videos/Index', [
            'videos' => VideoResource::collection($videos),
        ]);
    }

    /**
     * アップロード用の署名付き URL を発行し、動画の行を作る。
     */
    public function createUploadUrl(
        StoreVideoUploadUrlRequest $request,
        CreateVideoUploadUrlService $service,
    ): JsonResponse {
        $validated = $request->validated();

        $result = $service->handle(
            $request->user(),
            $validated['title'],
            $validated['mime_type'],
            (int) $validated['size_bytes'],
            isset($validated['duration_seconds']) ? (int) $validated['duration_seconds'] : null,
        );

        return response()->json($result);
    }

    /**
     * 期限が切れたアップロード用 URL を発行し直す。
     */
    public function refreshUploadUrl(
        Video $video,
        RefreshVideoUploadUrlService $service,
    ): JsonResponse {
        Gate::authorize('refreshUploadUrl', $video);

        return response()->json($service->handle($video));
    }

    /**
     * アップロードの完了を確かめて、動画を使える状態にする。
     */
    public function finalize(Video $video, FinalizeVideoService $service): JsonResponse
    {
        Gate::authorize('finalize', $video);

        return response()->json($service->handle($video));
    }

    /**
     * 再生用の署名付き URL を発行する（本人の動画だけ）。
     */
    public function streamUrl(Video $video, VideoStorageClient $storageClient): JsonResponse
    {
        Gate::authorize('streamUrl', $video);

        $result = $storageClient->temporaryUrl($video->storage_key, 10);

        return response()->json($result);
    }

    /**
     * 動画の情報（タイトルなど）を編集する。
     */
    public function update(
        UpdateVideoRequest $request,
        Video $video,
        UpdateVideoService $service,
    ): JsonResponse {
        Gate::authorize('update', $video);

        $updated = $service->handle($video, $request->validated());

        return response()->json([
            'video' => VideoResource::make($updated)->resolve(),
        ]);
    }

    /**
     * 動画を削除する。
     */
    public function destroy(Video $video, DeleteVideoService $service): JsonResponse
    {
        Gate::authorize('delete', $video);

        $service->handle($video);

        return response()->json(['deleted' => true]);
    }
}
