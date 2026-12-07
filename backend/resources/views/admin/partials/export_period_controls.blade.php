@php
    $exportPrefix = $exportPrefix ?? 'exportPeriod';
    $defaultPeriod = $defaultPeriod ?? 'monthly';
    $currentYear = (int) date('Y');
@endphp
<div class="col-md-2 col-sm-6">
    <label class="form-label small fw-bold mb-1">Report Period</label>
    <select name="period" class="form-select form-select-sm export-period-select" data-export-prefix="{{ $exportPrefix }}">
        <option value="daily" @selected($defaultPeriod === 'daily')>Per Day (Daily)</option>
        <option value="weekly" @selected($defaultPeriod === 'weekly')>Weekly</option>
        <option value="monthly" @selected($defaultPeriod === 'monthly')>Monthly</option>
        <option value="yearly" @selected($defaultPeriod === 'yearly')>Yearly</option>
        <option value="custom" @selected($defaultPeriod === 'custom')>Custom Range</option>
        <option value="all" @selected($defaultPeriod === 'all')>All Dates</option>
    </select>
</div>
<div class="col-md-2 col-sm-6 export-period-field" data-export-prefix="{{ $exportPrefix }}" data-periods="daily,weekly">
    <label class="form-label small fw-bold mb-1">Select Date</label>
    <input type="date" name="date" class="form-control form-control-sm" value="{{ date('Y-m-d') }}">
</div>
<div class="col-md-2 col-sm-6 export-period-field" data-export-prefix="{{ $exportPrefix }}" data-periods="monthly">
    <label class="form-label small fw-bold mb-1">Select Month</label>
    <input type="month" name="month" class="form-control form-control-sm" value="{{ date('Y-m') }}">
</div>
<div class="col-md-2 col-sm-6 export-period-field" data-export-prefix="{{ $exportPrefix }}" data-periods="yearly">
    <label class="form-label small fw-bold mb-1">Select Year</label>
    <select name="year" class="form-select form-select-sm">
        @for($y = $currentYear + 1; $y >= $currentYear - 5; $y--)
            <option value="{{ $y }}" @selected($y === $currentYear)>{{ $y }}</option>
        @endfor
    </select>
</div>
<div class="col-md-2 col-sm-6 export-period-field" data-export-prefix="{{ $exportPrefix }}" data-periods="custom">
    <label class="form-label small fw-bold mb-1">From Date</label>
    <input type="date" name="date_from" class="form-control form-control-sm" value="{{ now()->startOfMonth()->toDateString() }}">
</div>
<div class="col-md-2 col-sm-6 export-period-field" data-export-prefix="{{ $exportPrefix }}" data-periods="custom">
    <label class="form-label small fw-bold mb-1">To Date</label>
    <input type="date" name="date_to" class="form-control form-control-sm" value="{{ date('Y-m-d') }}">
</div>

@once
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    function syncExportPeriodFields(select) {
        const prefix = select.dataset.exportPrefix;
        const period = select.value;
        document.querySelectorAll(`.export-period-field[data-export-prefix="${prefix}"]`).forEach((box) => {
            const allowed = (box.dataset.periods || '').split(',');
            const active = allowed.includes(period);
            box.classList.toggle('d-none', !active);
            box.querySelectorAll('input, select').forEach((el) => {
                el.disabled = !active;
            });
        });
    }

    document.querySelectorAll('.export-period-select').forEach((select) => {
        syncExportPeriodFields(select);
        select.addEventListener('change', () => syncExportPeriodFields(select));
    });
});
</script>
@endpush
@endonce
