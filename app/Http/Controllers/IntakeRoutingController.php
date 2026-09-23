<?php

namespace App\Http\Controllers;

use App\Models\IntakeRoute;
use App\Services\IntakeRoutingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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

        $this->routing->saveGlobal($intakeRoute, $data, $request->user());

        return redirect()->route('admin.intake.index')->with('success', 'Intake assignment updated.');
    }
}
