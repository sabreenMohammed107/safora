{{-- A standing pill (EmployeeStanding): $standing, optional $text shown instead of the label. --}}
<span class="pill {{ $standing->tone() }} whitespace-nowrap"><i class="fa-solid {{ $standing->icon() }}"></i> {{ $text ?? $standing->label() }}</span>
