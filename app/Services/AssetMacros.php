<?php

namespace App\Services;

use App\Enums\ActionType;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\Location;
use App\Models\Maintenance;
use App\Models\MaintenanceType;
use App\Models\Setting;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One-click actions on an asset: check it in, move it, change its status and open or complete a maintenance, all or nothing.
 */
class AssetMacros
{
    public const MAX = 10;

    /** Bootstrap button colors. */
    public const COLORS = ['warning', 'primary', 'success', 'info', 'danger', 'default'];

    /** What to ask before a maintenance is opened. The fault is always asked, as every maintenance needs a name. */
    public const QUESTIONS = ['notes', 'supplier_id', 'sent_at', 'sent_via'];

    public const ANSWERS = ['optional', 'required', 'hidden'];

    /** The page to open after a maintenance was opened. */
    public const AFTER = ['repair', 'label', 'asset'];

    /** What a macro has besides a name. Macros saved by an older version get the missing parts from here. */
    public const BLANK = [
        'color' => 'warning',
        'category_ids' => [],
        'checkin' => false,
        'status_id' => null,
        'location_id' => null,
        'complete' => false,
        'maintenance_type_id' => null,
        'supplier_id' => null,
        'ask' => ['notes' => 'optional', 'supplier_id' => 'optional', 'sent_at' => 'optional', 'sent_via' => 'optional'],
        'after' => 'repair',
    ];

    /**
     * @return list<array{name: string, color: string, category_ids: list<int>, checkin: bool, status_id: ?int, location_id: ?int, complete: bool, maintenance_type_id: ?int, supplier_id: ?int, ask: array<string, string>, after: string}>
     */
    public static function all(): array
    {
        $saved = Setting::getSettings()?->asset_macros;

        return array_map(fn (array $macro) => $macro + self::BLANK, $saved === null ? self::defaults() : (json_decode($saved, true) ?: []));
    }

    /** Until someone edits the list, maintenance mode is there if the site has the status for it. */
    private static function defaults(): array
    {
        $status = Statuslabel::where('name', 'Maintenance Needed')->value('id');
        $type = MaintenanceType::where('name', 'Repair')->value('id') ?? MaintenanceType::orderBy('id')->value('id');

        return $status && $type ? [['name' => 'Maintenance mode', 'checkin' => true, 'status_id' => $status, 'maintenance_type_id' => $type]] : [];
    }

    /**
     * The macro behind a button. The name is sent, so a page opened before the list changed cannot run another macro.
     */
    public static function findFor(mixed $name, Asset $asset, User $user): array
    {
        $macro = collect(self::all())->firstWhere('name', $name);
        abort_unless($macro, 404);
        abort_unless(self::allowed($macro, $asset, $user), 403);

        return $macro;
    }

    /** Is this macro meant for this asset, and may the user do every step of it? */
    public static function allowed(array $macro, Asset $asset, User $user): bool
    {
        return ($macro['category_ids'] === [] || in_array($asset->model?->category_id, $macro['category_ids']))
            && $user->can('update', $asset)
            && (! $macro['checkin'] || ! $asset->assigned_to || $user->can('checkin', $asset))
            && (! ($macro['maintenance_type_id'] || $macro['complete']) || $user->can('update', Asset::class));
    }

    /**
     * What the macro will do to this asset, for the person about to run it.
     *
     * @return list<string>
     */
    public static function steps(array $macro, Asset $asset): array
    {
        $status = $macro['status_id'] ? Statuslabel::find($macro['status_id']) : null;
        $location = $macro['location_id'] ? Location::find($macro['location_id']) : null;

        return array_values(array_filter([
            $macro['checkin'] && $asset->assignedTo ? trans('macros.will_checkin', ['name' => $asset->assignedTo->display_name]) : null,
            $location ? trans('macros.will_move', ['location' => $location->name]) : null,
            $status ? trans('macros.will_set_status', ['status' => $status->name]) : null,
            $macro['complete'] ? trans('macros.will_complete') : null,
            $macro['maintenance_type_id'] ? trans('macros.will_open') : null,
        ]));
    }

    /**
     * @param  array{name?: string, notes?: ?string, supplier_id?: ?int, sent_at?: ?string, sent_via?: ?string}  $details  for the maintenance
     */
    public function run(array $macro, Asset $asset, User $user, array $details = []): ?Maintenance
    {
        $fail = fn (string $key) => throw ValidationException::withMessages(['macro' => trans('macros.'.$key)]);
        $status = $macro['status_id'] ? (Statuslabel::find($macro['status_id']) ?? $fail('missing_status')) : null;
        $location = $macro['location_id'] ? (Location::find($macro['location_id']) ?? $fail('missing_location')) : null;

        return DB::transaction(function () use ($macro, $asset, $user, $details, $status, $location, $fail) {
            $asset = Asset::whereKey($asset->id)->lockForUpdate()->firstOrFail();
            $checkin = $macro['checkin'] && $asset->assigned_to;
            if ((($status && ! $status->deployable) || $location) && $asset->assigned_to && ! $checkin) {
                $fail('still_assigned');
            }

            if ($macro['complete']) {
                $open = $asset->maintenances()->active()->get();
                $open->count() === 1 ? $this->complete($open->first(), $user) : $fail($open->isEmpty() ? 'none_open' : 'several_open');
            }

            // Recorded before the check-in, so the maintenance and its label remember who had the device.
            $maintenance = null;
            if ($macro['maintenance_type_id']) {
                if ($asset->maintenances()->active()->exists()) {
                    $fail('already_open');
                }
                $maintenance = new Maintenance($details);
                $maintenance->asset_id = $asset->id;
                $maintenance->maintenance_type_id = $macro['maintenance_type_id'];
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
                $asset->location_id = $location?->id ?? $asset->rtd_location_id;
                $asset->last_checkin = now()->format('Y-m-d H:i:s');
                if (! $asset->saveCheckin($target, $user, $macro['name'], $asset->last_checkin)) {
                    throw ValidationException::withMessages($asset->getErrors()->toArray() ?: ['macro' => trans('macros.failed')]);
                }
            } elseif ($status || $location) {
                $asset->location_id = $location?->id ?? $asset->location_id;
                if (! $asset->save()) {
                    throw ValidationException::withMessages($asset->getErrors()->toArray());
                }
            }

            return $maintenance;
        });
    }

    /** The same as the "Mark complete" button of a maintenance. */
    private function complete(Maintenance $maintenance, User $user): void
    {
        $maintenance->completed_at = now();
        $maintenance->completed_by = $user->id;
        $maintenance->asset_maintenance_time = (int) $maintenance->created_at->diffInDays(now(), true);
        $maintenance->saveQuietly();

        $log = new Actionlog;
        $log->item_type = Maintenance::class;
        $log->item_id = $maintenance->id;
        $log->target_type = Asset::class;
        $log->target_id = $maintenance->asset_id;
        $log->created_by = $user->id;
        $log->logaction(ActionType::MaintenanceComplete);
    }
}
