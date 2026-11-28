@extends('admin.layouts.app')
@section('title', 'Add Product')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1 small">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}" class="text-decoration-none text-muted">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="{{ route('admin.products.index') }}" class="text-decoration-none text-muted">Products</a></li>
                <li class="breadcrumb-item active text-success fw-semibold">Add New Product</li>
            </ol>
        </nav>
        <h2 class="h3 fw-bold text-dark mb-0 d-flex align-items-center gap-2">
            <i class="fas fa-plus-circle text-success"></i> Add New Product
        </h2>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('admin.products.index') }}" class="btn btn-outline-secondary px-3">
            <i class="fas fa-arrow-left me-1"></i> Cancel
        </a>
        <button type="submit" form="productForm" class="btn btn-primary px-4 shadow-sm fw-semibold">
            <i class="fas fa-check-circle me-1"></i> Create Product
        </button>
    </div>
</div>

<form id="productForm" action="{{ route('admin.products.store') }}" method="POST" enctype="multipart/form-data">
    @csrf
    @include('admin.products._form')

    <div class="card border-0 shadow-sm mt-4 mb-5 bg-white">
        <div class="card-body p-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <span class="text-muted small">
                <i class="fas fa-info-circle text-primary me-1"></i>
                Ensure all required fields marked with <span class="text-danger">*</span> are completed before saving.
            </span>
            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('admin.products.index') }}" class="btn btn-outline-secondary px-3">Cancel</a>
                <button type="submit" class="btn btn-primary px-4 shadow-sm fw-semibold">
                    <i class="fas fa-check-circle me-1"></i> Create Product
                </button>
            </div>
        </div>
    </div>
</form>
@endsection
