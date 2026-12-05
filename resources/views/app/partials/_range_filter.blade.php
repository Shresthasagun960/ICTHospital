@php($rangeExtras = $extras ?? [])
<form method="get" action="{{ $action }}" class="ihx-filter" aria-label="Date and branch filters">
    <div class="form-group">
        <label>Period</label>
        <div class="ihx-presets">
            @foreach (\App\Support\DateRange::PRESETS as $key => $label)
                @continue($key === 'custom')
                <a href="{{ $action . '?' . http_build_query(array_merge(request()->except(['range', 'from', 'to', 'page']), ['range' => $key])) }}" class="{{ $range->preset === $key ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>
    <input type="hidden" name="range" value="custom">
    <div class="form-group">
        <label for="rf-from">From</label>
        <input id="rf-from" type="date" name="from" class="form-control" value="{{ $range->fromDate() }}">
    </div>
    <div class="form-group">
        <label for="rf-to">To</label>
        <input id="rf-to" type="date" name="to" class="form-control" value="{{ $range->toDate() }}">
    </div>
    @if (isset($branches) && $branches->isNotEmpty())
        <div class="form-group">
            <label for="rf-branch">Branch</label>
            @if (! empty($branchLocked))
                <select id="rf-branch" class="form-control" disabled>
                    @foreach ($branches as $b)
                        @if ((int) $branchId === (int) $b->id)<option>{{ $b->name }}</option>@endif
                    @endforeach
                </select>
            @else
                <select id="rf-branch" name="branch" class="form-control">
                    <option value="">All branches</option>
                    @foreach ($branches as $b)
                        <option value="{{ $b->id }}" {{ (int) $branchId === (int) $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                    @endforeach
                </select>
            @endif
        </div>
    @endif
    @foreach ($rangeExtras as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <div class="form-group" style="min-width:auto">
        <button type="submit" class="btn btn-primary"><i class="glyphicon glyphicon-filter"></i> Apply</button>
    </div>
    <div class="form-group" style="min-width:auto;justify-content:flex-end">
        <span class="text-muted" style="font-size:13px">{{ $range->label() }} ({{ $range->days() }} day{{ $range->days() === 1 ? '' : 's' }})</span>
    </div>
</form>
