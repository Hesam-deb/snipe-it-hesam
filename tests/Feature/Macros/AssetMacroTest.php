<?php

namespace Tests\Feature\Macros;

use App\Models\Asset;
use App\Models\Maintenance;
use App\Models\MaintenanceType;
use App\Models\Setting;
use App\Models\Statuslabel;
use App\Models\User;
use Tests\TestCase;

class AssetMacroTest extends TestCase
{
    private function setUpMaintenanceMode(): Statuslabel
    {
        MaintenanceType::firstOrCreate(['name' => 'Repair']);

        return Statuslabel::factory()->create(['name' => 'Maintenance Needed', 'deployable' => 0, 'pending' => 0, 'archived' => 0]);
    }

    public function test_maintenance_mode_checks_in_changes_status_and_records_the_holder(): void
    {
        $status = $this->setUpMaintenanceMode();
        $holder = User::factory()->create();
        $asset = Asset::factory()->assignedToUser($holder)->create();

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->post(route('hardware.macro', $asset), ['macro' => 'Maintenance mode']);

        $maintenance = Maintenance::where('item_id', $asset->id)->sole();
        $response->assertRedirect(route('maintenances.edit', $maintenance));
        $asset->refresh();
        $this->assertNull($asset->assigned_to);
        $this->assertEquals($status->id, $asset->status_id);
        $this->assertEquals($holder->id, $maintenance->checked_out_to_id);
    }

    public function test_an_open_maintenance_stops_the_macro_without_changes(): void
    {
        $this->setUpMaintenanceMode();
        $holder = User::factory()->create();
        $asset = Asset::factory()->assignedToUser($holder)->create();
        $admin = User::factory()->superuser()->create();
        Maintenance::factory()->create(['asset_id' => $asset->id, 'completed_at' => null]);
        $before = $asset->fresh()->status_id;

        $this->actingAs($admin)->post(route('hardware.macro', $asset), ['macro' => 'Maintenance mode'])
            ->assertSessionHas('error');

        $this->assertEquals($holder->id, $asset->fresh()->assigned_to);
        $this->assertEquals($before, $asset->fresh()->status_id);
        $this->assertEquals(1, Maintenance::where('item_id', $asset->id)->count());
    }

    public function test_viewers_cannot_run_or_edit_macros(): void
    {
        $this->setUpMaintenanceMode();
        $asset = Asset::factory()->create();
        $viewer = User::factory()->viewAssets()->create();

        $this->actingAs($viewer)->post(route('hardware.macro', $asset), ['macro' => 'Maintenance mode'])->assertForbidden();
        $this->actingAs($viewer)->get(route('macros.edit'))->assertForbidden();
        $this->assertEquals(0, Maintenance::where('item_id', $asset->id)->count());
    }

    public function test_macros_can_be_edited_and_the_button_shows(): void
    {
        $status = $this->setUpMaintenanceMode();
        $admin = User::factory()->superuser()->create();
        $this->actingAs($admin)->get(route('macros.edit'))->assertOk()->assertSee('Maintenance mode');

        $this->actingAs($admin)->put(route('macros.update'), ['macros' => [
            ['name' => 'Retire', 'checkin' => '1', 'status_id' => $status->id, 'maintenance_type_id' => ''],
            ['name' => '', 'checkin' => '0'],
        ]])->assertRedirect(route('macros.edit'))->assertSessionHasNoErrors();

        $this->assertStringContainsString('Retire', Setting::getSettings()->asset_macros);
        $asset = Asset::factory()->create();
        $this->actingAs($admin)->get(route('hardware.show', $asset))->assertOk()->assertSee('Retire')->assertDontSee('Maintenance mode');
    }
}
