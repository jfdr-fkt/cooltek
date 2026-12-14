<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MediaPlacement;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreMediaRequest;
use App\Models\MediaItem;
use App\Models\ServiceType;
use App\Services\ActivityLogger;
use App\Services\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Photos and videos on the public home page (top banner, service cards, "Our work"). */
class MediaController extends Controller
{
    public function index(): View
    {
        $items = MediaItem::query()->orderBy('sort_order')->orderBy('media_id')->get();

        return view('admin.media', [
            'hero' => $items->firstWhere('placement', MediaPlacement::Hero),
            'servicePhotos' => $items->where('placement', MediaPlacement::Service)->keyBy('service_type_id'),
            'gallery' => $items->where('placement', MediaPlacement::Gallery)->values(),
            'services' => ServiceType::active()->orderBy('service_type_id')->get(),
        ]);
    }

    /**
     * One photo or video. The page's uploader sends several one after another (each its own
     * request, so a slow connection or a large video never has to carry them all at once) and
     * reads a short JSON answer; without JavaScript the form posts one file and gets the page back.
     */
    public function store(StoreMediaRequest $request, MediaService $media): RedirectResponse|JsonResponse
    {
        $placement = MediaPlacement::from($request->validated('placement'));
        $service = $placement === MediaPlacement::Service ? ServiceType::findOrFail($request->validated('service_type_id')) : null;
        $clipStart = $request->validated('clip_start');
        $clipEnd = $request->validated('clip_end');

        $item = $media->store(
            $request->file('file'),
            $placement,
            $service,
            $request->validated('alt_text'),
            $request->user(),
            poster: $request->file('poster'),
            clipStart: $clipStart === null ? null : (float) $clipStart,
            clipEnd: $clipEnd === null ? null : (float) $clipEnd,
        );
        $message = __(':kind added. It is now on the home page.', ['kind' => $item->kind->label()]);

        if ($request->expectsJson()) {
            return response()->json(['id' => $item->media_id, 'message' => $message], 201);
        }

        return redirect()->to(route('admin.media.index').'#'.$placement->value)->with('status', $message);
    }

    public function update(Request $request, MediaItem $media): RedirectResponse
    {
        $data = $request->validate([
            'alt_text' => ['nullable', 'string', 'min:3', 'max:150'],
            'is_visible' => ['sometimes', 'boolean'],
        ]);

        $old = $media->only(['alt_text', 'is_visible']);
        $media->alt_text = $data['alt_text'] ?? '';

        // Only gallery items can be hidden; single slots are replaced or deleted instead.
        if ($media->placement === MediaPlacement::Gallery) {
            $media->is_visible = $request->boolean('is_visible');
        }

        $media->save();

        ActivityLogger::log('media.updated', 'media', $media->media_id, $old, $media->only(['alt_text', 'is_visible']));

        return redirect()->to(route('admin.media.index').'#'.$media->placement->value)->with('status', __('Saved.'));
    }

    public function move(Request $request, MediaItem $media, MediaService $service): RedirectResponse
    {
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);

        $service->move($media, $data['direction'] === 'up' ? -1 : 1);

        return redirect()->to(route('admin.media.index').'#gallery');
    }

    public function destroy(Request $request, MediaItem $media, MediaService $service): RedirectResponse
    {
        $service->delete($media, $request->user());

        return redirect()->to(route('admin.media.index').'#'.$media->placement->value)
            ->with('status', __(':kind deleted.', ['kind' => $media->kind->label()]));
    }
}
