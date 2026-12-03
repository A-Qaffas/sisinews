<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Locale;
use App\Http\Controllers\Controller;
use App\Models\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The "choose from the library" grid (App\Filament\Support\MediaPicker) asks this for one page of thumbnails at a
 * time: newest first, PER_PAGE per request, only the small WebP addresses, so scrolling the library never loads the
 * full pictures. Registered as an authenticated panel route (AdminPanelProvider), so only signed-in, active staff
 * reach it, and the MediaPolicy decides who sees the library at all.
 */
class MediaSearchController extends Controller
{
    public const PER_PAGE = 30;

    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Media::class);

        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $page = max(1, min(1000, (int) $request->query('page', 1)));
        $locale = Locale::current();

        $rows = Media::query()
            ->shown()
            ->matching($search)
            ->orderByDesc('id')
            ->skip(($page - 1) * self::PER_PAGE)
            ->take(self::PER_PAGE + 1)
            ->get(['id', 'path', 'alt_ar', 'alt_en', 'width', 'height']);

        return response()->json([
            'items' => $rows->take(self::PER_PAGE)->map(fn (Media $media): array => [
                'id' => $media->getKey(),
                'thumb' => $media->thumbUrl(),
                'caption' => $media->caption($locale),
                'width' => $media->width,
                'height' => $media->height,
            ])->values(),
            'more' => $rows->count() > self::PER_PAGE,
        ])->header('Cache-Control', 'private, no-store');
    }
}
