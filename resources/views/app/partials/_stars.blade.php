@if ($value === null || $value === '')
    <span class="text-muted">-</span>
@else
    @php($rounded = (int) round((float) $value))
    <span class="ihx-stars" title="{{ number_format((float) $value, 1) }} out of 5" aria-label="{{ number_format((float) $value, 1) }} out of 5 stars">@for ($i = 1; $i <= 5; $i++)<span class="{{ $i <= $rounded ? '' : 'off' }}">&#9733;</span>@endfor</span>
    @if (! empty($showNumber))<small class="text-muted">{{ number_format((float) $value, 1) }}</small>@endif
@endif
