@php($fields = $draft['fields'] ?? [])
<div class="detail-grid">
@foreach(['student_name'=>'Student name','student_id'=>'Student ID','program'=>'Course / program','year_level'=>'Year level','section'=>'Section','semester'=>'Semester','school_year'=>'School year'] as $field=>$label)
<div class="detail-item"><span>{{ $label }}</span><strong>{{ $fields[$field] ?? '—' }}</strong></div>
@endforeach
</div>
<div class="table-responsive mt-3"><table class="table app-table"><thead><tr><th>EDP</th><th>Subject</th><th>Type</th><th>Units</th><th>Days</th><th>Time</th><th>Room</th></tr></thead><tbody>
@foreach($draft['subjects'] ?? [] as $subject)<tr>@foreach(['edp_code','subject_code','type','units','days','time','room'] as $field)<td>{{ $subject[$field] ?? '' }}</td>@endforeach</tr>@endforeach
</tbody></table></div>
