<section class="app-card" id="meeting-history">
    <div class="section-title"><h2>Appointment history</h2></div>
    <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th scope="col">Meeting</th><th scope="col">Schedule</th><th scope="col">Staff / Location</th><th scope="col">Status</th></tr></thead>
        <tbody>
        @foreach($case->appointments->sortByDesc('meeting_number') as $meeting)
            <tr data-meeting-id="{{ $meeting->id }}">
                <td><strong>Meeting {{ $meeting->meeting_number }}</strong>@if((int)$case->current_appointment_id === (int)$meeting->id)<br><small>Current</small>@endif</td>
                <td>{{ $meeting->local_scheduled_start->format('M d, Y') }}<br><small>{{ $meeting->local_scheduled_start->format('g:i A') }}–{{ $meeting->local_scheduled_end->format('g:i A') }}</small></td>
                <td>{{ $meeting->faculty?->name }}<br><small>{{ $meeting->mode }} · {{ $meeting->location_or_link }}</small></td>
                <td><span class="status-badge status-{{ $meeting->status }}">{{ str($meeting->status)->replace('_', ' ')->title() }}</span></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</section>
