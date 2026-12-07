<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Banner;

class BannerApiController extends Controller
{
    public function index()
    {
        $banners = Banner::where('status', 'active')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Banner $banner) => [
                'id' => $banner->id,
                'title' => $banner->title,
                'image' => $banner->image_url,
                'link' => $banner->link,
                'button_text' => $banner->button_text,
                'sort_order' => $banner->sort_order,
            ]);

        // Do not send records whose media was removed outside the banner
        // delete flow. The storefront can then fall back to its built-in hero.
        $banners = $banners->filter(fn (array $banner) => $banner['image'] !== null)->values();

        return response()->json([
            'success' => true,
            'message' => 'Banners fetched successfully.',
            'data' => $banners,
        ]);
    }

    public function offerPopups()
    {
        $raw = json_decode((string) \App\Models\Setting::get('homepage_offer_popups', '[]'), true);
        if (! is_array($raw)) {
            $raw = [];
        }

        $active = array_values(array_filter($raw, fn ($item) => ! empty($item['is_active'])));

        usort($active, fn ($a, $b) => ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0)));

        $data = array_map(function ($item) {
            $mediaUrl = $item['media_url'] ?? '';
            $mediaType = $item['media_type'] ?? 'image';

            if (! empty($item['media_path'])) {
                $mediaUrl = route('media.file', ['path' => $item['media_path']]);
                $ext = strtolower(pathinfo($item['media_path'], PATHINFO_EXTENSION));
                if (in_array($ext, ['mp4', 'webm', 'mov', 'm4v', 'ogg'], true)) {
                    $mediaType = 'video';
                }
            }

            return [
                'id' => $item['id'] ?? uniqid('popup_'),
                'title' => $item['title'] ?? '',
                'media_type' => $mediaType,
                'media_url' => $mediaUrl,
                'link' => $item['link'] ?? '',
                'button_text' => $item['button_text'] ?? 'Claim Offer',
                'sort_order' => (int) ($item['sort_order'] ?? 0),
            ];
        }, $active);

        $data = array_values(array_filter($data, fn ($item) => ! empty($item['media_url'])));

        return response()->json([
            'success' => true,
            'message' => 'Homepage offer popups fetched successfully.',
            'data' => $data,
        ]);
    }
}
