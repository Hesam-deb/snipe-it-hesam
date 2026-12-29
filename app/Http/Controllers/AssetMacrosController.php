<?php

namespace App\Http\Controllers;

use App\Http\Requests\RunAssetMacroRequest;
use App\Http\Requests\UpdateAssetMacrosRequest;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Location;
use App\Models\MaintenanceType;
use App\Models\Setting;
use App\Models\Statuslabel;
use App\Models\Supplier;
use App\Services\AssetMacros;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class AssetMacrosController extends Controller
{
    public function edit(): View
    {
        return view('macros.edit', [
            'macros' => AssetMacros::all(),
            'options' => [
                'categories' => Category::where('category_type', 'asset')->orderBy('name')->pluck('name', 'id'),
                'statuses' => Statuslabel::orderBy('name')->pluck('name', 'id'),
                'locations' => Location::orderBy('name')->pluck('name', 'id'),
                'types' => MaintenanceType::orderBy('name')->pluck('name', 'id'),
                'suppliers' => Supplier::orderBy('name')->pluck('name', 'id'),
            ],
        ]);
    }

    public function update(UpdateAssetMacrosRequest $request): RedirectResponse
    {
        $settings = Setting::getSettings();
        $settings->asset_macros = json_encode($request->macros(), JSON_UNESCAPED_UNICODE);

        if (! $settings->save()) {
            return redirect()->back()->withInput()->withErrors($settings->getErrors());
        }

        return redirect()->route('macros.edit')->with('success', trans('macros.saved'));
    }

    /**
     * Asks what the workshop label needs, before a macro that opens a maintenance runs.
     */
    public function prepare(Request $request, Asset $asset): View|RedirectResponse
    {
        $macro = AssetMacros::findFor($request->input('macro'), $asset, $request->user());
        abort_unless($macro['maintenance_type_id'], 404);

        if ($asset->maintenances()->active()->exists()) {
            return redirect()->route('hardware.show', $asset)->with('error', trans('macros.already_open'));
        }

        return view('macros.run', [
            'macro' => $macro,
            'asset' => $asset,
            'steps' => AssetMacros::steps($macro, $asset),
        ]);
    }

    public function run(RunAssetMacroRequest $request, Asset $asset, AssetMacros $macros): RedirectResponse
    {
        $macro = $request->assetMacro;

        try {
            $maintenance = $macros->run($macro, $asset, $request->user(), $request->details());
        } catch (ValidationException $e) {
            return redirect()->route('hardware.show', $asset)->with('error', implode(' ', Arr::flatten($e->errors())));
        }
        $done = trans('macros.done', ['name' => $macro['name']]);

        return match ($maintenance ? $macro['after'] : 'asset') {
            'repair' => redirect()->route('maintenances.show', $maintenance)->with('success', $done),
            'label' => redirect()->route('maintenances.workshop-label', $maintenance),
            default => redirect()->route('hardware.show', $asset)->with('success', $done),
        };
    }
}
