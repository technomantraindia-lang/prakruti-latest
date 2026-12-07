<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Services\ImageUploadService;
use Illuminate\Http\Request;

class BannerController extends Controller
{
    public function __construct(private ImageUploadService $uploader) {}

    public function index()
    {
        $banners = Banner::orderBy('sort_order')->orderBy('id')->paginate(20);
        $offerPopups = json_decode((string) \App\Models\Setting::get('homepage_offer_popups', '[]'), true);
        if (! is_array($offerPopups)) {
            $offerPopups = [];
        }

        return view('admin.banners.index', compact('banners', 'offerPopups'));
    }

    public function create()
    {
        return view('admin.banners.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'images' => 'required|array|min:1',
            'images.*' => 'required|image|max:5120',
            'link' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'status' => 'required|in:active,inactive',
        ]);

        $sortOrder = (int) ($data['sort_order'] ?? 0);
        foreach ($request->file('images', []) as $index => $image) {
            Banner::create([
                'title' => count($request->file('images', [])) > 1 ? $data['title'] . ' ' . ($index + 1) : $data['title'],
                'image' => $this->uploader->upload($image, 'banners'),
                'link' => $data['link'] ?? null,
                'button_text' => 'Shop Now',
                'sort_order' => $sortOrder + $index,
                'status' => $data['status'],
            ]);
        }

        return redirect()->route('admin.banners.index')->with('success', 'Banner image(s) added successfully.');
    }

    public function edit(Banner $banner)
    {
        return view('admin.banners.edit', compact('banner'));
    }

    public function update(Request $request, Banner $banner)
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'image' => 'nullable|image|max:5120',
            'link' => 'nullable|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'status' => 'required|in:active,inactive',
        ]);

        if ($request->hasFile('image')) {
            $this->uploader->delete($banner->image);
            $data['image'] = $this->uploader->upload($request->file('image'), 'banners');
        }

        $data['button_text'] = 'Shop Now';
        $banner->update($data);

        return redirect()->route('admin.banners.index')->with('success', 'Banner updated successfully.');
    }

    public function updateOrder(Request $request)
    {
        $data = $request->validate([
            'orders' => 'required|array',
            'orders.*' => 'nullable|integer|min:0',
        ]);

        foreach ($data['orders'] as $id => $sortOrder) {
            Banner::whereKey($id)->update(['sort_order' => (int) $sortOrder]);
        }

        return redirect()->route('admin.banners.index')->with('success', 'Banner order saved successfully.');
    }

    public function destroy(Banner $banner)
    {
        $image = $banner->image;
        $banner->delete();
        $this->uploader->delete($image);

        return redirect()->route('admin.banners.index')->with('success', 'Banner deleted successfully.');
    }

    public function saveOfferPopups(Request $request)
    {
        $request->validate([
            'popups' => 'nullable|array',
            'popups.*.title' => 'nullable|string|max:255',
            'popups.*.media_file' => 'nullable|file|mimetypes:image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime|max:51200',
        ], [
            'popups.*.title.max' => 'Poster Title must not exceed 255 characters.',
            'popups.*.media_file.mimetypes' => 'Offer Poster file must be an image (JPG, PNG, WebP, GIF) or video (MP4, WebM, MOV).',
            'popups.*.media_file.max' => 'Offer Poster file must not be larger than 50 MB.',
        ], [
            'popups.*.title' => 'Poster Title',
            'popups.*.media_file' => 'Poster Image or Video',
        ]);

        $raw = $request->input('popups', []);
        $files = $request->file('popups', []);
        $parsed = [];
        $sortOrder = 0;
        $rowErrors = [];
        $rowNum = 0;

        foreach ($raw as $index => $item) {
            $rowNum++;
            $id = ! empty($item['id']) ? $item['id'] : uniqid('popup_');
            $title = trim((string) ($item['title'] ?? ''));
            $mediaPath = $item['existing_media_path'] ?? null;
            $mediaType = in_array($item['existing_media_type'] ?? ($item['media_type'] ?? ''), ['image', 'video'], true)
                ? ($item['existing_media_type'] ?? $item['media_type'])
                : 'image';

            $uploadedFile = $files[$index]['media_file'] ?? null;
            if ($uploadedFile) {
                if (! $uploadedFile->isValid()) {
                    $rowErrors["popups.{$index}.media_file"] = "Offer Poster #{$rowNum}: " . $uploadedFile->getErrorMessage();
                    continue;
                }

                $mime = strtolower((string) $uploadedFile->getMimeType());
                $ext = strtolower((string) $uploadedFile->getClientOriginalExtension());
                $mediaType = (str_starts_with($mime, 'video/') || in_array($ext, ['mp4', 'webm', 'mov', 'm4v', 'ogg'], true))
                    ? 'video'
                    : 'image';

                $uploaded = $this->uploader->upload($uploadedFile, 'popups');
                if ($mediaPath) {
                    $this->uploader->delete($mediaPath);
                }
                $mediaPath = $uploaded;
            } elseif ($mediaPath) {
                $ext = strtolower(pathinfo($mediaPath, PATHINFO_EXTENSION));
                if (in_array($ext, ['mp4', 'webm', 'mov', 'm4v', 'ogg'], true)) {
                    $mediaType = 'video';
                }
            }

            if ($title === '' && empty($mediaPath)) {
                continue;
            }

            if ($title === '') {
                $rowErrors["popups.{$index}.title"] = "Offer Poster #{$rowNum}: Please enter a Poster Title.";
                continue;
            }

            if (empty($mediaPath)) {
                $rowErrors["popups.{$index}.media_file"] = "Offer Poster #{$rowNum} ({$title}): Please upload an image or video for this poster.";
                continue;
            }

            $parsed[] = [
                'id' => $id,
                'title' => $title,
                'media_type' => $mediaType,
                'media_path' => $mediaPath,
                'media_url' => '',
                'link' => '',
                'button_text' => '',
                'sort_order' => $sortOrder++,
                'is_active' => ! empty($item['is_active']),
            ];
        }

        if (! empty($rowErrors)) {
            return redirect()->back()->withErrors($rowErrors)->withInput();
        }

        \App\Models\Setting::set('homepage_offer_popups', json_encode(array_values($parsed)));

        return redirect()->route('admin.banners.index')->with('success', 'Homepage promotional offer posters saved successfully.');
    }
}
