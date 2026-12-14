<?php

namespace App\Http\Requests\Admin;

use App\Enums\MediaPlacement;
use App\Models\MediaItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Upload a home page photo or video. Allowed: JPG, PNG, WebP photos and MP4/WebM
 * videos (detected from the file content, not the name). SVG and other formats that
 * can carry scripts are refused. The service layer re-checks every file.
 *
 * A video may come with a cover picture (poster, a frame the uploader picked) and the
 * part of it that plays (clip_start / clip_end, in seconds).
 */
class StoreMediaRequest extends FormRequest
{
    public const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public const VIDEO_TYPES = ['video/mp4', 'video/webm'];

    /** A video cover picture is one still frame: small. */
    public const MAX_POSTER_KB = 3072;

    /** Clip times above this (one hour) are not from a real upload of up to 40 MB. */
    public const MAX_CLIP_SECONDS = 3600;

    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        return [
            'placement' => ['required', Rule::enum(MediaPlacement::class)],
            'service_type_id' => [
                Rule::requiredIf($this->input('placement') === MediaPlacement::Service->value),
                'nullable', 'integer', Rule::exists('service_types', 'service_type_id'),
            ],
            'file' => [
                'required', 'file',
                'mimetypes:'.implode(',', [...self::IMAGE_TYPES, ...self::VIDEO_TYPES]),
                'max:'.config('cooltek.media.max_video_kb'),
            ],
            'alt_text' => ['required', 'string', 'min:3', 'max:150'],
            'poster' => ['nullable', 'file', 'mimetypes:'.implode(',', self::IMAGE_TYPES), 'max:'.self::MAX_POSTER_KB],
            'clip_start' => ['nullable', 'numeric', 'min:0', 'max:'.self::MAX_CLIP_SECONDS],
            'clip_end' => ['nullable', 'numeric', 'min:0.5', 'max:'.self::MAX_CLIP_SECONDS],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->has('file') || ! $this->file('file')) {
                    return;
                }

                $isVideo = in_array($this->file('file')->getMimeType(), self::VIDEO_TYPES, true);
                $placement = MediaPlacement::tryFrom((string) $this->input('placement'));

                if (! $isVideo && $this->file('file')->getSize() > config('cooltek.media.max_image_kb') * 1024) {
                    $validator->errors()->add('file', __('Photos can be up to :size MB.', ['size' => config('cooltek.media.max_image_kb') / 1024]));
                }

                if (! $isVideo && ($this->file('poster') || $this->filled('clip_start') || $this->filled('clip_end'))) {
                    $validator->errors()->add('file', __('A cover picture and a start or end time are only for videos.'));
                }

                if ($this->filled('clip_start') && $this->filled('clip_end')
                    && (float) $this->input('clip_end') - (float) $this->input('clip_start') < 0.5) {
                    $validator->errors()->add('clip_end', __('The video must end after it starts.'));
                }

                if ($isVideo && $placement === MediaPlacement::Service) {
                    $validator->errors()->add('file', __('Service cards use a photo. Add videos to "Our work" or the top banner.'));
                }

                if ($placement === MediaPlacement::Gallery
                    && MediaItem::query()->where('placement', MediaPlacement::Gallery)->count() >= config('cooltek.media.max_gallery_items')) {
                    $validator->errors()->add('file', __('The gallery is full (:count items). Delete an old one first.', ['count' => config('cooltek.media.max_gallery_items')]));
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'file.mimetypes' => __('Use a JPG, PNG or WebP photo, or an MP4 video.'),
            'file.max' => __('Videos can be up to :size MB. Try a shorter clip.', ['size' => config('cooltek.media.max_video_kb') / 1024]),
            'file.uploaded' => __('The upload failed. The file may be too big.'),
            'alt_text.required' => __('Write a short description of what it shows (for example: "Cleaning a split-type unit in Tagum").'),
        ];
    }

    public function attributes(): array
    {
        return ['alt_text' => __('description'), 'file' => __('file')];
    }
}
