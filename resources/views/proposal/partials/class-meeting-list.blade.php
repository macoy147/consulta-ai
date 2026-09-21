@forelse($offering->meetings as $meeting)
    <div class="mb-2" data-class-meeting-display>
        <span>{{ $meeting->day_of_week }}</span><br>
        <small>{{ \Carbon\Carbon::parse($meeting->start_time)->format('g:i A') }}–{{ \Carbon\Carbon::parse($meeting->end_time)->format('g:i A') }}@if($meeting->room_or_link)<br>{{ $meeting->room_or_link }}@endif · {{ $meeting->delivery_mode }}</small>
    </div>
@empty
    <span class="status-badge status-pending">Schedule unavailable</span>
@endforelse
