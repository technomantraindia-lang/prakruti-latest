@extends('admin.layouts.app')

@section('title', 'Home Banners')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h2 class="mb-1">Home Banners</h2>
        <p class="text-muted mb-0">Upload homepage banners, preview every image, and drag them into the storefront order.</p>
    </div>
    <a href="{{ route('admin.banners.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Add Banner Images</a>
</div>

<div class="alert alert-success border-0 shadow-sm">
    <strong>Recommended banner size:</strong> 1920 x 720 px, PNG/JPG/WebP, max 5 MB each. On mobile, the center of each image is used, so keep important text and products near the center.
</div>

<div class="card">
    <div class="card-body">
        <form id="banner-order-form" method="POST" action="{{ route('admin.banners.updateOrder') }}">
            @csrf
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th style="width: 160px;">Preview</th>
                            <th>Title</th>
                            <th>Link</th>
                            <th style="width: 150px;">Order</th>
                            <th>Status</th>
                            <th style="width: 150px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="banner-order-list">
                        @forelse ($banners as $banner)
                            <tr draggable="true" data-banner-id="{{ $banner->id }}" class="banner-order-row">
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="banner-drag-handle text-muted" title="Drag to reorder" aria-label="Drag to reorder"><i class="fas fa-grip-vertical"></i></span>
                                        @if($banner->image_url)
                                            <img src="{{ $banner->image_url }}" alt="{{ $banner->title }}" class="rounded border bg-light" style="width: 110px; height: 58px; object-fit: cover;">
                                        @else
                                            <div class="rounded border bg-light text-muted d-flex align-items-center justify-content-center text-center small" style="width: 110px; height: 58px;">Image unavailable</div>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <strong>{{ $banner->title }}</strong>
                                    <div class="text-muted small">CTA: Shop Now</div>
                                </td>
                                <td>
                                    @if($banner->link)
                                        <span class="small">{{ $banner->link }}</span>
                                    @else
                                        <span class="text-muted small">No link</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border banner-order-label">{{ $loop->iteration }}</span>
                                    <input type="hidden" name="orders[{{ $banner->id }}]" value="{{ $loop->index }}" class="banner-order-input">
                                </td>
                                <td><span class="badge bg-{{ $banner->status === 'active' ? 'success' : 'secondary' }}">{{ ucfirst($banner->status) }}</span></td>
                                <td>
                                    <a href="{{ route('admin.banners.edit', $banner) }}" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>
                                    <button type="submit" form="delete-banner-{{ $banner->id }}" class="btn btn-sm btn-outline-danger" title="Delete banner"><i class="fas fa-trash"></i></button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No banners added yet. The storefront will use the built-in default banner until you upload one.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($banners->count())
                <button type="submit" form="banner-order-form" class="btn btn-primary"><i class="fas fa-save"></i> Save Banner Order</button>
            @endif
        </form>

        @foreach ($banners as $banner)
            <form id="delete-banner-{{ $banner->id }}" action="{{ route('admin.banners.destroy', $banner) }}" method="POST" onsubmit="return confirm('Delete this banner?')">
                @csrf @method('DELETE')
            </form>
        @endforeach

        <div class="mt-3">
            {{ $banners->links() }}
        </div>
    </div>
</div>

<!-- 🎁 Homepage Promotional Offer Popups (Posters Queue) -->
<div class="card mt-4 border-0 shadow-sm">
    <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="fs-4">🎁</span>
            <div>
                <h4 class="mb-0 fw-bold text-dark">Homepage Promotional Offer Posters</h4>
                <p class="text-muted small mb-0">Upload offer posters (image or video) with a title. Shown automatically as a popup when customers open or refresh the homepage.</p>
            </div>
        </div>
        <button type="button" class="btn btn-outline-success btn-sm fw-semibold" id="addPopupRowBtn">
            <i class="fas fa-plus me-1"></i> Add Offer Poster
        </button>
    </div>

    <div class="card-body p-3 p-md-4">
        <form method="POST" action="{{ route('admin.banners.saveOfferPopups') }}" enctype="multipart/form-data" id="offerPopupsForm">
            @csrf

            <div class="table-responsive">
                <table class="table align-middle" id="popupsTable">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 120px;">Preview</th>
                            <th style="min-width: 220px;">Poster Title *</th>
                            <th style="min-width: 260px;">Poster Image or Video *</th>
                            <th style="width: 90px;" class="text-center">Active</th>
                            <th style="width: 70px;" class="text-center">Remove</th>
                        </tr>
                    </thead>
                    <tbody id="popupsTableBody">
                        @forelse($offerPopups as $idx => $popup)
                            @php
                                $popupMediaUrl = $popup['media_url'] ?? '';
                                if (!empty($popup['media_path'])) {
                                    $popupMediaUrl = route('media.file', ['path' => $popup['media_path']]);
                                }
                                $isVid = ($popup['media_type'] ?? 'image') === 'video';
                            @endphp
                            <tr class="popup-row" data-index="{{ $idx }}">
                                <input type="hidden" name="popups[{{ $idx }}][id]" value="{{ $popup['id'] ?? uniqid('popup_') }}">
                                <input type="hidden" name="popups[{{ $idx }}][existing_media_path]" value="{{ $popup['media_path'] ?? '' }}">
                                <input type="hidden" name="popups[{{ $idx }}][existing_media_type]" value="{{ $popup['media_type'] ?? 'image' }}">
                                <td>
                                    <div class="popup-preview-box rounded border bg-light d-flex align-items-center justify-content-center overflow-hidden" style="width: 100px; height: 64px;">
                                        @if($popupMediaUrl)
                                            @if($isVid)
                                                <video src="{{ $popupMediaUrl }}" class="w-100 h-100" style="object-fit: cover;" muted playsinline></video>
                                            @else
                                                <img src="{{ $popupMediaUrl }}" alt="{{ $popup['title'] ?? 'Poster' }}" class="w-100 h-100" style="object-fit: cover;">
                                            @endif
                                        @else
                                            <span class="text-muted small">No Media</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <input type="text" name="popups[{{ $idx }}][title]" class="form-control form-control-sm" value="{{ $popup['title'] ?? '' }}" placeholder="e.g. Festival Special 20% Off" required>
                                </td>
                                <td>
                                    <input type="file" name="popups[{{ $idx }}][media_file]" class="form-control form-control-sm popup-media-file-input" accept="image/*,video/mp4,video/webm,video/quicktime" {{ empty($popupMediaUrl) ? 'required' : '' }}>
                                    <small class="text-muted">Upload poster image (PNG/JPG/WebP) or video (MP4/WebM).</small>
                                </td>
                                <td class="text-center">
                                    <div class="form-check form-switch d-inline-block mb-0">
                                        <input type="checkbox" name="popups[{{ $idx }}][is_active]" value="1" class="form-check-input" @checked(!empty($popup['is_active']))>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-outline-danger btn-sm remove-popup-btn" title="Delete poster"><i class="fas fa-trash"></i></button>
                                </td>
                            </tr>
                        @empty
                            <tr id="noPopupsRow">
                                <td colspan="5" class="text-center text-muted py-4">
                                    No promotional offer posters added yet. Click <strong>"+ Add Offer Poster"</strong> above to add one.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="d-flex justify-content-end mt-3">
                <button type="submit" class="btn btn-success"><i class="fas fa-save me-1"></i> Save Offer Posters</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('styles')
<style>
    .banner-order-row { cursor: grab; transition: background-color .15s ease, opacity .15s ease; }
    .banner-order-row:active { cursor: grabbing; }
    .banner-order-row.is-dragging { opacity: .45; background: #f3edd7; }
    .banner-order-row.drop-target { box-shadow: inset 0 3px 0 #2d5a27; }
    .banner-drag-handle { cursor: grab; font-size: 1.05rem; }
</style>
@endpush

@push('scripts')
<script>
    (() => {
        const list = document.getElementById('banner-order-list');
        if (!list) return;

        let draggedRow = null;

        const refreshOrder = () => {
            [...list.querySelectorAll('.banner-order-row')].forEach((row, index) => {
                row.querySelector('.banner-order-label').textContent = index + 1;
                row.querySelector('.banner-order-input').value = index;
            });
        };

        list.querySelectorAll('.banner-order-row').forEach((row) => {
            row.addEventListener('dragstart', (event) => {
                draggedRow = row;
                row.classList.add('is-dragging');
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', row.dataset.bannerId);
            });

            row.addEventListener('dragend', () => {
                row.classList.remove('is-dragging');
                list.querySelectorAll('.drop-target').forEach((item) => item.classList.remove('drop-target'));
                draggedRow = null;
                refreshOrder();
            });

            row.addEventListener('dragover', (event) => {
                event.preventDefault();
                if (!draggedRow || draggedRow === row) return;

                const bounds = row.getBoundingClientRect();
                const insertAfter = event.clientY > bounds.top + bounds.height / 2;
                list.querySelectorAll('.drop-target').forEach((item) => item.classList.remove('drop-target'));
                row.classList.add('drop-target');
                list.insertBefore(draggedRow, insertAfter ? row.nextSibling : row);
            });

            row.addEventListener('dragleave', () => row.classList.remove('drop-target'));
        });

        refreshOrder();
    })();

    // Promotional Offer Popups Dynamic Rows (Title + Image/Video only)
    (() => {
        const addBtn = document.getElementById('addPopupRowBtn');
        const tableBody = document.getElementById('popupsTableBody');
        const noRow = document.getElementById('noPopupsRow');
        if (!addBtn || !tableBody) return;

        let nextIdx = tableBody.querySelectorAll('.popup-row').length + 10;

        function bindRowEvents(row) {
            const removeBtn = row.querySelector('.remove-popup-btn');
            if (removeBtn) {
                removeBtn.onclick = function () {
                    row.remove();
                    if (tableBody.querySelectorAll('.popup-row').length === 0 && noRow) {
                        noRow.style.display = '';
                    }
                };
            }

            const fileInput = row.querySelector('.popup-media-file-input');
            const previewBox = row.querySelector('.popup-preview-box');
            if (fileInput && previewBox) {
                fileInput.addEventListener('change', function () {
                    const file = this.files?.[0];
                    if (!file) return;
                    const url = URL.createObjectURL(file);
                    previewBox.innerHTML = '';
                    if (file.type.startsWith('video/')) {
                        const vid = document.createElement('video');
                        vid.src = url;
                        vid.className = 'w-100 h-100';
                        vid.style.objectFit = 'cover';
                        vid.muted = true;
                        vid.playsInline = true;
                        previewBox.appendChild(vid);
                    } else {
                        const img = document.createElement('img');
                        img.src = url;
                        img.className = 'w-100 h-100';
                        img.style.objectFit = 'cover';
                        img.onload = () => URL.revokeObjectURL(url);
                        previewBox.appendChild(img);
                    }
                });
            }
        }

        addBtn.addEventListener('click', () => {
            if (noRow) noRow.style.display = 'none';
            const tr = document.createElement('tr');
            tr.className = 'popup-row';
            tr.dataset.index = nextIdx;
            tr.innerHTML = `
                <input type="hidden" name="popups[${nextIdx}][id]" value="popup_${Date.now()}_${Math.random().toString(36).substring(2, 7)}">
                <input type="hidden" name="popups[${nextIdx}][existing_media_path]" value="">
                <input type="hidden" name="popups[${nextIdx}][existing_media_type]" value="image">
                <td>
                    <div class="popup-preview-box rounded border bg-light d-flex align-items-center justify-content-center overflow-hidden" style="width: 100px; height: 64px;">
                        <span class="text-muted small">New</span>
                    </div>
                </td>
                <td>
                    <input type="text" name="popups[${nextIdx}][title]" class="form-control form-control-sm" placeholder="e.g. Festival Special 20% Off" required>
                </td>
                <td>
                    <input type="file" name="popups[${nextIdx}][media_file]" class="form-control form-control-sm popup-media-file-input" accept="image/*,video/mp4,video/webm,video/quicktime" required>
                    <small class="text-muted">Upload poster image (PNG/JPG/WebP) or video (MP4/WebM).</small>
                </td>
                <td class="text-center">
                    <div class="form-check form-switch d-inline-block mb-0">
                        <input type="checkbox" name="popups[${nextIdx}][is_active]" value="1" class="form-check-input" checked>
                    </div>
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-outline-danger btn-sm remove-popup-btn" title="Delete poster"><i class="fas fa-trash"></i></button>
                </td>
            `;
            tableBody.appendChild(tr);
            bindRowEvents(tr);
            nextIdx++;
        });

        tableBody.querySelectorAll('.popup-row').forEach(bindRowEvents);
    })();
</script>
@endpush

