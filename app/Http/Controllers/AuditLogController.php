<?php
namespace App\Http\Controllers;
use App\Models\AuditLog;
use App\Services\AuditService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->isAdmin(),403);
        $filters=$request->validate([
            'action'=>['nullable',Rule::in(AuditService::ACTIONS)], 'actor_id'=>['nullable','integer','min:1'],
            'from'=>['nullable','date_format:Y-m-d'],
            'to'=>array_filter(['nullable','date_format:Y-m-d',$request->filled('from') ? 'after_or_equal:from' : null]),
        ]);
        $query=AuditLog::query();
        if (!empty($filters['action'])) $query->where('action',$filters['action']);
        if (!empty($filters['actor_id'])) $query->where('actor_user_id',$filters['actor_id']);
        if (!empty($filters['from'])) $query->where('occurred_at','>=',CarbonImmutable::createFromFormat('!Y-m-d',$filters['from'],'Asia/Manila')->utc());
        if (!empty($filters['to'])) $query->where('occurred_at','<',CarbonImmutable::createFromFormat('!Y-m-d',$filters['to'],'Asia/Manila')->addDay()->utc());
        return view('admin.audit-logs',['logs'=>$query->orderByDesc('occurred_at')->orderByDesc('id')->paginate(30)->withQueryString(),'actions'=>AuditService::ACTIONS]);
    }
}
