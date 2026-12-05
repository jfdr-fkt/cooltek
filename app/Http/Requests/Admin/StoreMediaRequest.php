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
 */
class StoreMediaRequest extends FormRequest
{
    public const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public const VIDEO_TYPES = ['video/mp4', 'video/webm'];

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
                    $validator->errors()->add('file', 'Photos can be up to '.(config('cooltek.media.max_image_kb') / 1024).' MB.');
                }

                if ($isVideo && $placement === MediaPlacement::Service) {
                    $validator->errors()->add('file', 'Service cards use a photo. Add videos to "Our work" or the top banner.');
                }

                if ($placement === MediaPlacement::Gallery
                    && MediaItem::query()->where('placement', MediaPlacement::Gallery)->count() >= config('cooltek.media.max_gallery_items')) {
                    $validator->errors()->add('file', 'The gallery is full ('.config('cooltek.media.max_gallery_items').' items). Delete an old one first.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'file.mimetypes' => 'Use a JPG, PNG or WebP photo, or an MP4 video.',
            'file.max' => 'Videos can be up to '.(config('cooltek.media.max_video_kb') / 1024).' MB. Try a shorter clip.',
            'file.uploaded' => 'The upload failed. The file may be too big.',
            'alt_text.required' => 'Write a short description of what it shows (for example: "Cleaning a split-type unit in Tagum").',
        ];
    }

    public function attributes(): array
    {
        return ['alt_text' => 'description', 'file' => 'file'];
    }
}
