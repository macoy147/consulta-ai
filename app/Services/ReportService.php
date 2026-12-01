<?php

namespace App\Services;

use App\Models\{ConsultationCase, Referral, User};
use App\Support\{CaseAccess, PriorityLabel, SchoolTime};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ReportService
{
    private const STATUS_LABELS = [
        'open'=>'Open', 'in_progress'=>'In progress', 'awaiting_student'=>'Awaiting student',
        'scheduled'=>'Scheduled', 'appointment_confirmed'=>'Appointment confirmed',
        'reschedule_requested'=>'Reschedule requested', 'referred'=>'Referred',
        'resolved'=>'Resolved', 'closed'=>'Closed', 'rejected'=>'Rejected', 'cancelled'=>'Cancelled',
    ];
    private const PRIORITY_LABELS = ['low'=>'Low', 'normal'=>'Normal', 'medium'=>'Medium', 'high'=>'High', 'urgent'=>'Urgent'];

    public function normalizeFilters(array $input): array
    {
        $validated=Validator::make($input,[
            'from'=>['nullable','date_format:Y-m-d'],
            'to'=>['nullable','date_format:Y-m-d'],
        ])->validate();
        $from=($validated['from'] ?? null) ?: SchoolTime::today()->startOfMonth()->toDateString();
        $to=($validated['to'] ?? null) ?: SchoolTime::today()->toDateString();
        $start=CarbonImmutable::createFromFormat('!Y-m-d',$from,SchoolTime::ZONE);
        $end=CarbonImmutable::createFromFormat('!Y-m-d',$to,SchoolTime::ZONE);
        if ($end->lt($start)) throw ValidationException::withMessages(['to'=>'Choose an end date on or after the start date.']);
        if ($start->diffInDays($end)+1>366) throw ValidationException::withMessages(['to'=>'Choose a date range of 366 days or less.']);
        return ['from'=>$from,'to'=>$to];
    }

    public function build(User $user, string $from, string $to): array
    {
        $user=User::whereKey($user->id)->where('account_status','active')->first();
        abort_unless($user && $user->hasRole(User::ROLE_FACULTY,User::ROLE_DEAN,User::ROLE_GUIDANCE_SAO,User::ROLE_ADMIN),403);
        ['from'=>$from,'to'=>$to]=$this->normalizeFilters(compact('from','to'));
        $start=CarbonImmutable::createFromFormat('!Y-m-d',$from,SchoolTime::ZONE);
        $end=CarbonImmutable::createFromFormat('!Y-m-d',$to,SchoolTime::ZONE);
        $lower=$start->utc();
        $upper=$end->addDay()->utc();

        $cases=$user->isAdmin() ? ConsultationCase::query() : CaseAccess::scopeFullCases(ConsultationCase::query(),$user);
        $cases->where('opened_at','>=',$lower)->where('opened_at','<',$upper);
        $referrals=$user->isAdmin() ? Referral::query() : CaseAccess::scopeReferrals(Referral::query(),$user);
        $referrals->where('referred_at','>=',$lower)->where('referred_at','<',$upper);
        // Aggregation reads no case narratives, categories, identities or referral summaries.
        $caseRows=(clone $cases)->with('request.triageLog')->get(['id','consultation_request_id','case_status','priority','opened_at']);
        foreach ($caseRows as $row) $row->priority = $row->validatedPriority() ?? 'pending';
        $referralRows=(clone $referrals)->get(['referred_at']);
        $daily=[];
        for($day=$start; $day->lte($end); $day=$day->addDay()) {
            $date=$day->toDateString();
            $daily[$date]=['date'=>$date,'cases'=>0,'referrals'=>0];
        }
        foreach($caseRows as $case) $daily[SchoolTime::local($case->opened_at)->toDateString()]['cases']++;
        foreach($referralRows as $referral) $daily[SchoolTime::local($referral->referred_at)->toDateString()]['referrals']++;

        return [
            'counts'=>[
                'requests'=>$caseRows->count(),
                'openCases'=>$caseRows->whereNotIn('case_status',CaseLifecycleService::TERMINAL_CASES)->count(),
                'resolvedCases'=>$caseRows->whereIn('case_status',['resolved','closed'])->count(),
                'referrals'=>$referralRows->count(),
            ],
            'byStatus'=>$this->groupCounts($caseRows,'case_status',self::STATUS_LABELS),
            'byPriority'=>$this->groupCounts($caseRows,'priority',array_map(PriorityLabel::display(...),self::PRIORITY_LABELS) + ['pending'=>'Pending review']),
            'daily'=>array_values($daily),
            'roleLabel'=>$user->roleLabel(),
            'from'=>$from,'to'=>$to,'generatedAt'=>SchoolTime::now(),
            'scopeLabel'=>match($user->role) {
                User::ROLE_ADMIN=>'System totals', User::ROLE_FACULTY=>'My cases',
                User::ROLE_DEAN=>'Department academic cases', User::ROLE_GUIDANCE_SAO=>'Assigned support cases',
            },
            'recentCases'=>$user->isAdmin() ? collect() : (clone $cases)->with(['request','student'])->orderByDesc('opened_at')->orderByDesc('id')->take(15)->get(),
        ];
    }

    private function groupCounts($rows, string $field, array $labels): array
    {
        $counts=array_fill_keys(array_values($labels),0);
        $counts['Other']=0;
        foreach($rows as $row) {
            $value=is_string($row->{$field}) ? strtolower(trim($row->{$field})) : '';
            $counts[$labels[$value] ?? 'Other']++;
        }
        $result=[];
        foreach($counts as $label=>$total) if($total>0) $result[]=['label'=>$label,'total'=>$total];
        return $result;
    }
}
