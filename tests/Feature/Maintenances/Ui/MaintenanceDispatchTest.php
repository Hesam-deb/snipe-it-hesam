<?php

namespace Tests\Feature\Maintenances\Ui;

use App\Models\Asset;
use App\Models\Maintenance;
use App\Models\MaintenanceType;
use App\Models\User;

test('how and when a device was sent is kept apart from the maintenance date', function () {
    $this->settings->set(['maintenance_sent_via_options' => "Alex\r\n\r\nCourier - front desk"]);
    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('maintenances.create'))
        ->assertOk()
        ->assertSee(['<option value="Alex"', '<option value="Courier - front desk"'], false);

    $form = [
        'name' => 'Screen', 'selected_assets' => [Asset::factory()->create()->id], 'maintenance_type_id' => MaintenanceType::factory()->create()->id,
        'start_date' => '2026-12-20', 'sent_via' => 'Courier - front desk', 'sent_at' => '2026-12-23',
    ];
    $this->post(route('maintenances.store'), $form)->assertSessionHasNoErrors();
    $maintenance = Maintenance::sole();
    expect($maintenance->start_date->toDateString())->toBe('2026-12-20')
        ->and($maintenance->sent_at->toDateString())->toBe('2026-12-23');

    $this->settings->set(['maintenance_sent_via_options' => null]);
    $this->get(route('maintenances.edit', $maintenance))->assertSee('<option value="Courier - front desk" selected', false);
    $this->get(route('maintenances.show', $maintenance))->assertSee('Courier - front desk');
    $this->get(route('maintenances.workshop-label', $maintenance))->assertDontSee('Courier - front desk');

    $this->put(route('maintenances.update', $maintenance), ['sent_via' => 'Alex', 'sent_at' => ''] + $form)->assertSessionHasNoErrors();
    expect($maintenance->fresh()->sent_via)->toBe('Alex')->and($maintenance->fresh()->sent_at)->toBeNull();
    $this->get(route('maintenances.workshop-label', $maintenance))->assertSee('<bdi data-field="sent_at"></bdi>', false);
});
