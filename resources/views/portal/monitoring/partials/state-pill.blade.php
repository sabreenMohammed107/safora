{{-- A task / point state pill. Expects $state (MonitoringTaskState|null). --}}
@if ($state)
    <span class="pill {{ $state->tone() }} text-[11px]"><i class="fa-solid {{ $state->icon() }}"></i> {{ $state->label() }}</span>
@else
    <span class="pill bg-canvas text-ink/50 text-[11px]">{{ __('monitoring.state.none') }}</span>
@endif
