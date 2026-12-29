<?php

namespace Tests\Feature\Macros;

use App\Models\Asset;
use App\Models\Category;
use App\Models\Location;
use App\Models\Maintenance;
use App\Models\MaintenanceType;
use App\Models\Setting;
use App\Models\Statuslabel;
use App\Models\Supplier;
use App\Models\User;
use Tests\TestCase;

class AssetMacroTest extends TestCase
{
    /** One card of the settings page, as the browser sends it. */
    private function macroInput(array $changes): array
    {
        return $changes + ['name' => 'Macro', 'color' => 'info', 'checkin' => '0', 'status_id' => '', 'location_id' => '', 'maintenance' => 'none', 'maintenance_type_id' => '', 'supplier_id' => '', 'after' => 'repair'];
    }

    private function setUpMaintenanceMode(): Statuslabel
    {
        MaintenanceType::firstOrCreate(['name' => 'Repair']);

        return Statuslabel::factory()->create(['name' => 'Maintenance Needed', 'deployable' => 0, 'pending' => 0, 'archived' => 0]);
    }

    public function test_maintenance_mode_checks_in_changes_status_and_records_the_holder(): void
    {
        $status = $this->setUpMaintenanceMode();
        $holder = User::factory()->create();
        $supplier = Supplier::factory()->create();
        $asset = Asset::factory()->assignedToUser($holder)->create();

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->post(route('hardware.macro', $asset), [
                'macro' => 'Maintenance mode',
                'name' => 'Screen flickers',
                'notes' => 'After five minutes',
                'supplier_id' => $supplier->id,
                'sent_at' => '2026-12-28',
                'sent_via' => 'Courier',
            ]);

        $maintenance = Maintenance::where('item_id', $asset->id)->sole();
        $response->assertRedirect(route('maintenances.show', $maintenance));
        $asset->refresh();
        $this->assertNull($asset->assigned_to);
        $this->assertEquals($status->id, $asset->status_id);
        $this->assertEquals($holder->id, $maintenance->checked_out_to_id);
        $this->assertEquals(
            ['Screen flickers', 'After five minutes', $supplier->id, '2026-12-28', 'Courier'],
            [$maintenance->name, $maintenance->notes, $maintenance->supplier_id, $maintenance->sent_at->format('Y-m-d'), $maintenance->sent_via],
        );
    }

    public function test_the_fault_is_asked_for_before_anything_changes(): void
    {
        $this->setUpMaintenanceMode();
        $asset = Asset::factory()->assignedToUser(User::factory()->create(['first_name' => 'Holder', 'last_name' => 'Person', 'display_name' => null]))->create();
        $form = route('hardware.macro.prepare', ['asset' => $asset, 'macro' => 'Maintenance mode']);
        $this->actingAs(User::factory()->superuser()->create());

        $this->get(route('hardware.show', $asset))->assertOk()->assertSee($form);
        $this->get($form)->assertOk()->assertSee(['Holder Person', 'Maintenance Needed', 'name="supplier_id"', 'name="sent_via"'], false);
        $this->from($form)->post(route('hardware.macro', $asset), ['macro' => 'Maintenance mode', 'name' => ''])
            ->assertRedirect($form)->assertSessionHasErrors('name');

        $this->assertNotNull($asset->fresh()->assigned_to);
        $this->assertEquals(0, Maintenance::where('item_id', $asset->id)->count());
    }

    public function test_a_macro_without_maintenance_runs_without_questions(): void
    {
        $status = $this->setUpMaintenanceMode();
        $this->settings->set(['asset_macros' => json_encode([['name' => 'Retire', 'checkin' => false, 'status_id' => $status->id, 'maintenance_type_id' => null]])]);
        $asset = Asset::factory()->create();
        $this->actingAs(User::factory()->superuser()->create());

        $this->get(route('hardware.macro.prepare', ['asset' => $asset, 'macro' => 'Retire']))->assertNotFound();
        $this->post(route('hardware.macro', $asset), ['macro' => 'Retire'])->assertRedirect(route('hardware.show', $asset))->assertSessionHas('success');

        $this->assertEquals($status->id, $asset->fresh()->status_id);
    }

    public function test_an_open_maintenance_stops_the_macro_without_changes(): void
    {
        $this->setUpMaintenanceMode();
        $holder = User::factory()->create();
        $asset = Asset::factory()->assignedToUser($holder)->create();
        $admin = User::factory()->superuser()->create();
        Maintenance::factory()->create(['asset_id' => $asset->id, 'completed_at' => null]);
        $before = $asset->fresh()->status_id;

        $this->actingAs($admin)->get(route('hardware.macro.prepare', ['asset' => $asset, 'macro' => 'Maintenance mode']))
            ->assertRedirect(route('hardware.show', $asset))->assertSessionHas('error');
        $this->actingAs($admin)->post(route('hardware.macro', $asset), ['macro' => 'Maintenance mode', 'name' => 'Broken'])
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

        $this->actingAs($viewer)->get(route('hardware.macro.prepare', ['asset' => $asset, 'macro' => 'Maintenance mode']))->assertForbidden();
        $this->actingAs($viewer)->post(route('hardware.macro', $asset), ['macro' => 'Maintenance mode'])->assertForbidden();
        $this->actingAs($viewer)->get(route('macros.edit'))->assertForbidden();
        $this->assertEquals(0, Maintenance::where('item_id', $asset->id)->count());
    }

    public function test_macros_can_be_edited_and_the_button_shows(): void
    {
        $status = $this->setUpMaintenanceMode();
        $admin = User::factory()->superuser()->create();
        $this->actingAs($admin)->get(route('settings.index'))->assertOk()->assertSee(route('macros.edit'));
        $this->actingAs($admin)->get(route('macros.edit'))->assertOk()->assertSee('Maintenance mode');

        $this->actingAs($admin)->put(route('macros.update'), ['macros' => [
            7 => $this->macroInput(['name' => 'Retire', 'checkin' => '1', 'status_id' => $status->id]),
        ]])->assertRedirect(route('macros.edit'))->assertSessionHasNoErrors();

        $this->assertStringContainsString('Retire', Setting::getSettings()->asset_macros);
        $asset = Asset::factory()->create();
        $this->actingAs($admin)->get(route('hardware.show', $asset))->assertOk()->assertSee('Retire')->assertDontSee('Maintenance mode');
    }

    public function test_bad_macros_are_rejected_and_shown_again(): void
    {
        $this->actingAs(User::factory()->superuser()->create());
        $bad = [
            'macros.0.name' => ['name' => ''],
            'macros.0.checkin' => ['name' => 'Does nothing'],
            'macros.0.maintenance_type_id' => ['maintenance' => 'open'],
            'macros.0.color' => ['checkin' => '1', 'color' => 'x" onclick="'],
        ];

        foreach ($bad as $error => $changes) {
            $this->from(route('macros.edit'))->put(route('macros.update'), ['macros' => [$this->macroInput($changes)]])->assertSessionHasErrors($error);
            $this->get(route('macros.edit'))->assertOk();
        }
        $same = $this->macroInput(['checkin' => '1']);
        $this->put(route('macros.update'), ['macros' => [$same, $same]])->assertSessionHasErrors('macros.0.name');
        $this->assertNull(Setting::first()->asset_macros);
    }

    public function test_back_from_repair_completes_the_repair_and_moves_the_asset(): void
    {
        $status = Statuslabel::factory()->rtd()->create();
        $location = Location::factory()->create();
        $asset = Asset::factory()->create();
        $admin = User::factory()->superuser()->create();
        $this->actingAs($admin)->put(route('macros.update'), ['macros' => [
            $this->macroInput(['name' => 'Back', 'status_id' => $status->id, 'location_id' => $location->id, 'maintenance' => 'complete']),
        ]])->assertSessionHasNoErrors();
        $run = fn () => $this->post(route('hardware.macro', $asset), ['macro' => 'Back'])->assertRedirect(route('hardware.show', $asset));

        $run()->assertSessionHas('error', trans('macros.none_open'));
        $maintenance = Maintenance::factory()->create(['asset_id' => $asset->id, 'completed_at' => null]);
        $second = Maintenance::factory()->create(['asset_id' => $asset->id, 'completed_at' => null]);
        $run()->assertSessionHas('error', trans('macros.several_open'));
        $this->assertNotEquals($location->id, $asset->fresh()->location_id);

        $second->forceDelete();
        $this->get(route('hardware.show', $asset))->assertOk()->assertSee($location->name);
        $run()->assertSessionHas('success');

        $this->assertNotNull($maintenance->fresh()->completed_at);
        $this->assertEquals($admin->id, $maintenance->fresh()->completed_by);
        $this->assertEquals([$status->id, $location->id], [$asset->fresh()->status_id, $asset->fresh()->location_id]);
        $this->assertDatabaseHas('action_logs', ['item_type' => Maintenance::class, 'item_id' => $maintenance->id, 'action_type' => 'completed']);
    }

    public function test_the_questions_default_workshop_and_next_page_follow_the_macro(): void
    {
        $type = MaintenanceType::firstOrCreate(['name' => 'Repair']);
        $supplier = Supplier::factory()->create();
        $asset = Asset::factory()->create();
        $this->actingAs(User::factory()->superuser()->create())->put(route('macros.update'), ['macros' => [
            $this->macroInput(['name' => 'Send', 'maintenance' => 'open', 'maintenance_type_id' => $type->id, 'supplier_id' => $supplier->id, 'after' => 'label',
                'ask' => ['notes' => 'required', 'supplier_id' => 'hidden', 'sent_at' => 'optional', 'sent_via' => 'hidden']]),
        ]])->assertSessionHasNoErrors();

        $this->get(route('hardware.macro.prepare', ['asset' => $asset, 'macro' => 'Send']))->assertOk()
            ->assertSee('name="notes"', false)->assertDontSee('name="supplier_id"', false)->assertDontSee('name="sent_via"', false);
        $this->post(route('hardware.macro', $asset), ['macro' => 'Send', 'name' => 'Broken'])->assertSessionHasErrors('notes');
        $response = $this->post(route('hardware.macro', $asset), ['macro' => 'Send', 'name' => 'Broken', 'notes' => 'Screen', 'supplier_id' => 999999, 'sent_via' => 'Forged']);

        $maintenance = Maintenance::where('item_id', $asset->id)->sole();
        $response->assertRedirect(route('maintenances.workshop-label', $maintenance));
        $this->assertEquals([$supplier->id, null, 'Screen'], [$maintenance->supplier_id, $maintenance->sent_via, $maintenance->notes]);
    }

    public function test_a_macro_for_other_categories_is_hidden_and_refused(): void
    {
        $asset = Asset::factory()->create();
        $other = Category::factory()->create(['category_type' => 'asset']);
        $this->actingAs(User::factory()->superuser()->create())->put(route('macros.update'), ['macros' => [
            $this->macroInput(['name' => 'Everywhere', 'checkin' => '1', 'category_ids' => [$asset->model->category_id]]),
            $this->macroInput(['name' => 'Elsewhere', 'checkin' => '1', 'category_ids' => [$other->id]]),
        ]])->assertSessionHasNoErrors();

        $this->get(route('hardware.show', $asset))->assertOk()->assertSee('Everywhere')->assertDontSee('Elsewhere');
        $this->post(route('hardware.macro', $asset), ['macro' => 'Elsewhere'])->assertForbidden();
    }
}
