<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Maintenance;
use App\Models\MaintenanceType;
use App\Models\Setting;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One-click actions on an asset: record a maintenance, check it in and change its status, all or nothing.
 */
class AssetMacros
{
    public const MAX = 10;

    /**
     * @return list<array{name: string, checkin: bool, status_id: ?int, maintenance_type_id: ?int}>
     */
    public static function all(): array
    {
        $saved = Setting::getSettings()?->asset_macros;

        return $saved === null ? self::defaults() : (json_decode($saved, true) ?: []);
    }

    /** Until someone edits the list, maintenance mode is there if the site has the status for it. */
    private static function defaults(): array
    {
        $status = Statuslabel::where('name', 'Maintenance Needed')->value('id');
        $type = MaintenanceType::where('name', 'Repair')->value('id') ?? MaintenanceType::orderBy('id')->value('id');

        return $status && $type ? [['name' => 'Maintenance mode', 'checkin' => true, 'status_id' => $status, 'maintenance_type_id' => $type]] : [];
    }

    /** The first thing the user may not do, if any. */
    public static function allowed(array $macro, Asset $asset, User $user): bool
    {
        return $user->can('update', $asset)
            && (! $macro['checkin'] || ! $asset->assigned_to || $user->can('checkin', $asset))
            && (! $macro['maintenance_type_id'] || $user->can('update', Asset::class));
    }

    public function run(array $macro, Asset $asset, User $user): ?Maintenance
    {
        $fail = fn (string $key) => throw ValidationException::withMessages(['macro' => trans('macros.'.$key)]);
        $status = $macro['status_id'] ? (Statuslabel::find($macro['status_id']) ?? $fail('missing_status')) : null;

        return DB::transaction(function () use ($macro, $asset, $user, $status, $fail) {
            $asset = Asset::whereKey($asset->id)->lockForUpdate()->firstOrFail();
            $checkin = $macro['checkin'] && $asset->assigned_to;
            if ($status && ! $status->deployable && $asset->assigned_to && ! $checkin) {
                $fail('still_assigned');
            }

            // Recorded before the check-in, so the maintenance and its label remember who had the device.
            $maintenance = null;
            if ($macro['maintenance_type_id']) {
                if ($asset->maintenances()->active()->exists()) {
                    $fail('already_open');
                }
                $maintenance = new Maintenance;
                $maintenance->asset_id = $asset->id;
                $maintenance->maintenance_type_id = $macro['maintenance_type_id'];
                $maintenance->name = $macro['name'];
                $maintenance->start_date = now();
                $maintenance->is_warranty = false;
                $maintenance->responsible_party_id = $user->id;
                $maintenance->created_by = $user->id;
                if (! $maintenance->save()) {
                    throw ValidationException::withMessages($maintenance->getErrors()->toArray());
                }
            }

            if ($status) {
                $asset->status_id = $status->id;
            }
            if ($checkin) {
                $target = $asset->assignedTo ?? $fail('missing_target');
                $asset->expected_checkin = null;
                $asset->accepted = null;
                $asset->assignedTo()->disassociate($asset);
                $asset->location_id = $asset->rtd_location_id;
                $asset->last_checkin = now()->format('Y-m-d H:i:s');
                if (! $asset->saveCheckin($target, $user, $macro['name'], $asset->last_checkin)) {
                    throw ValidationException::withMessages($asset->getErrors()->toArray() ?: ['macro' => trans('macros.failed')]);
                }
            } elseif ($status && ! $asset->save()) {
                throw ValidationException::withMessages($asset->getErrors()->toArray());
            }

            return $maintenance;
        });
    }
}
