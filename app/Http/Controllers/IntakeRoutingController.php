<?php

namespace App\Http\Controllers;

use App\Models\IntakeRoute;
use App\Services\AuditService;
use App\Services\IntakeRoutingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class IntakeRoutingController extends Controller
{
    public function __construct(private readonly IntakeRoutingService $routing) {}

    public function index(): View
    {
        $routes = IntakeRoute::whereIn('route_code', array_keys(IntakeRoute::SLOTS))->with(['recipient', 'updatedBy'])->orderBy('id')->get();
        return view('proposal.intake-routing', [
            'routes' => $routes,
            'slots' => IntakeRoute::SLOTS,
            'statuses' => $routes->mapWithKeys(fn (IntakeRoute $route) => [$route->id => $this->routing->status($route)]),
            'candidates' => collect(IntakeRoute::SLOTS)->mapWithKeys(fn ($slot, $code) => [
                $code => $this->routing->eligibleQuery($code)->orderBy('name')->get(),
            ]),
        ]);
    }

    public function update(Request $request, IntakeRoute $intakeRoute): RedirectResponse
    {
        abort_unless(isset(IntakeRoute::SLOTS[$intakeRoute->route_code]), 404);
        $data = $request->validate([
            'mode' => ['required', Rule::in(IntakeRoute::MODES)],
            'recipient_user_id' => ['exclude_unless:mode,assigned', 'required_if:mode,assigned', 'integer', 'min:1'],
            'revision' => ['required', 'integer', 'min:0'],
        ]);

        DB::transaction(function () use ($intakeRoute, $request, $data) {
            $locked = IntakeRoute::whereKey($intakeRoute->id)->lockForUpdate()->firstOrFail();
            if ($locked->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'This assignment changed. Refresh the page and try again.']);
            }
            $recipient = null;
            if ($data['mode'] === 'assigned') {
                $recipient = $this->routing->eligibleQuery($locked->route_code)->whereKey($data['recipient_user_id'])->lockForUpdate()->first();
                if (! $recipient) {
                    throw ValidationException::withMessages(['recipient_user_id' => 'Choose an active account with the required role.']);
                }
            }
            $locked->update([
                'mode' => $data['mode'],
                'recipient_user_id' => $recipient?->id,
                'updated_by' => $request->user()->id,
                'revision' => $locked->revision + 1,
            ]);
            app(AuditService::class)->log('academic.intake_updated', $request->user(), $locked, [
                'assigned_role' => IntakeRoute::SLOTS[$locked->route_code]['role'],
                'assigned_user_id' => $recipient?->id,
                'record_revision' => $locked->revision,
                'intake_mode' => $locked->mode,
            ]);
        });

        return redirect()->route('admin.intake.index')->with('success', 'Intake assignment updated.');
    }
}
