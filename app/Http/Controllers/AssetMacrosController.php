<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\MaintenanceType;
use App\Models\Setting;
use App\Models\Statuslabel;
use App\Services\AssetMacros;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AssetMacrosController extends Controller
{
    public function edit(): View
    {
        return view('macros.edit', [
            'macros' => AssetMacros::all(),
            'statuses' => Statuslabel::orderBy('name')->pluck('name', 'id'),
            'types' => MaintenanceType::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        // A row left without a name is how a macro is removed, and how the spare row stays unused.
        $request->merge(['macros' => array_values(array_filter((array) $request->input('macros'), fn ($macro) => filled($macro['name'] ?? null)))]);
        $data = $request->validate([
            'macros' => ['array', 'max:'.AssetMacros::MAX],
            'macros.*.name' => ['required', 'string', 'max:60'],
            'macros.*.checkin' => ['required', 'boolean'],
            'macros.*.status_id' => ['nullable', 'integer', 'exists:status_labels,id'],
            'macros.*.maintenance_type_id' => ['nullable', 'integer', 'exists:maintenance_types,id'],
        ]);
        $settings = Setting::getSettings();
        $settings->asset_macros = json_encode(array_map(fn (array $macro) => [
            'name' => $macro['name'],
            'checkin' => (bool) $macro['checkin'],
            'status_id' => isset($macro['status_id']) ? (int) $macro['status_id'] : null,
            'maintenance_type_id' => isset($macro['maintenance_type_id']) ? (int) $macro['maintenance_type_id'] : null,
        ], $data['macros'] ?? []), JSON_UNESCAPED_UNICODE);

        if (! $settings->save()) {
            return redirect()->back()->withInput()->withErrors($settings->getErrors());
        }

        return redirect()->route('macros.edit')->with('success', trans('macros.saved'));
    }

    public function run(Request $request, Asset $asset, AssetMacros $macros): RedirectResponse
    {
        // The name is sent too, so a button on a page opened before the list changed cannot run another macro.
        $macro = collect(AssetMacros::all())->firstWhere('name', $request->input('macro'));
        abort_unless($macro, 404);
        abort_unless(AssetMacros::allowed($macro, $asset, $request->user()), 403);

        try {
            $maintenance = $macros->run($macro, $asset, $request->user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->route('hardware.show', $asset)->with('error', implode(' ', \Illuminate\Support\Arr::flatten($e->errors())));
        }
        $done = trans('macros.done', ['name' => $macro['name']]);

        return $maintenance
            ? redirect()->route('maintenances.edit', $maintenance)->with('success', $done)
            : redirect()->route('hardware.show', $asset)->with('success', $done);
    }
}
