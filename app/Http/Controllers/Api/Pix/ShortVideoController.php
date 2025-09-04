<?php

namespace App\Http\Controllers\Api\Pix;

use App\Http\Controllers\Controller;
use App\Media;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use App\Jobs\VideoPipeline\VideoHlsPipeline;

class ShortVideoController extends Controller
{
    public function upload(Request $request)
    {
        $this->middleware(['auth:api']);
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'file' => 'required|file|mimetypes:video/mp4,video/webm,video/quicktime|max:51200', // 50MB
            'caption' => 'nullable|string|max:500',
        ]);
        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->first()], 422);
        }

        $file = $request->file('file');

        // TODO: enforce 15-60 seconds duration after probing via ffmpeg or mediainfo

        $disk = config('filesystems.cloud');
        $path = 'shorts/'.date('Y/m/d').'/'.Str::random(32).'.'.$file->getClientOriginalExtension();
        $stored = Storage::disk($disk)->put($path, file_get_contents($file->getRealPath()));

        if (! $stored) {
            return response()->json(['error' => 'Upload failed'], 500);
        }

        $media = Media::create([
            'user_id' => $user->id,
            'profile_id' => $user->profile_id,
            'media_path' => $path,
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'storage_disk' => $disk,
            's3_key' => $path,
            'transcoding_status' => 'pending',
        ]);

        // Local dev fallback using ffmpeg HLS pipeline if enabled
        if (config('media.hls.enabled')) {
            dispatch(new VideoHlsPipeline($media));
            $media->transcoding_status = 'processing';
            $media->save();
        }

        return response()->json([
            'id' => $media->id,
            'status' => $media->transcoding_status,
            'original' => Storage::disk($disk)->url($path),
        ], 201);
    }

    public function feed(Request $request)
    {
        $this->middleware(['auth:api']);

        $cursor = (int) ($request->input('cursor') ?? 0);
        $limit = min((int) ($request->input('limit') ?? 10), 30);

        $query = Media::whereIn('mime', ['video/mp4','video/webm','video/quicktime'])
            ->whereNotNull('hls_path')
            ->orderByDesc('id');
        if ($cursor > 0) {
            $query->where('id', '<', $cursor);
        }

        $items = $query->limit($limit)->get()->map(function ($m) {
            $disk = $m->storage_disk ?? config('filesystems.cloud');
            return [
                'id' => $m->id,
                'hls' => $m->hls_path ? Storage::disk($disk)->url($m->hls_path) : null,
                'poster' => $m->poster_path ? Storage::disk($disk)->url($m->poster_path) : $m->thumbnailUrl(),
                'width' => $m->width,
                'height' => $m->height,
                'duration' => $m->duration_seconds,
                'caption' => $m->caption ?? null,
                'likes' => $m->likes_count ?? 0,
            ];
        });

        $next = $items->count() ? $items->last()['id'] : null;

        return response()->json([
            'items' => $items,
            'next' => $next,
        ]);
    }

    public function status(Request $request, $id)
    {
        $media = Media::findOrFail($id);
        $disk = $media->storage_disk ?? config('filesystems.cloud');
        return response()->json([
            'id' => $media->id,
            'status' => $media->transcoding_status,
            'hls' => $media->hls_path ? Storage::disk($disk)->url($media->hls_path) : null,
        ]);
    }
}
