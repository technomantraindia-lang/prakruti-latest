@if (session('success'))
    <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
        <i class="fas fa-check-circle me-2"></i>{{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif
@if (session('error'))
    <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
        <i class="fas fa-exclamation-circle me-2"></i>{{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif
@if (isset($errors) && $errors->any())
    <div class="alert alert-danger alert-dismissible fade show shadow-sm border-danger" role="alert" id="adminValidationErrorBanner">
        <div class="d-flex align-items-start gap-2">
            <i class="fas fa-exclamation-triangle mt-1 fs-5 flex-shrink-0"></i>
            <div class="flex-grow-1">
                <strong>Could not save — please fix the following problem(s):</strong>
                <ul class="mb-0 mt-1 ps-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    </div>
@endif
@if (session('import_errors'))
    <div class="alert alert-warning alert-dismissible fade show shadow-sm" role="alert">
        <strong>CSV rows skipped:</strong>
        <ul class="mb-0 mt-2">
            @foreach (session('import_errors') as $importError)
                <li>{{ $importError }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif
