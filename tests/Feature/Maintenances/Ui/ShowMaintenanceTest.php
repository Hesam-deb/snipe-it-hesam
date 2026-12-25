<?php

namespace Tests\Feature\Maintenances\Ui;

use App\Models\Company;
use App\Models\Maintenance;
use App\Models\User;
use Tests\TestCase;

class ShowMaintenanceTest extends TestCase
{
    public function test_page_renders()
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('maintenances.show', Maintenance::factory()->create()->id))
            ->assertOk();
    }

    public function test_page_renders_history_tab_and_history_table()
    {
        $maintenance = Maintenance::factory()->create();

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('maintenances.show', $maintenance))
            ->assertOk()
            ->assertSee(trans('general.history'))
            ->assertSee(route('api.maintenances.history', $maintenance), false);
    }

    public function test_workshop_label_page_renders()
    {
        $this->settings->set(['workshop_label_design' => json_encode(['language' => 'fa-IR'])]);
        $sender = User::factory()->create(['phone' => '021-555-0100']);
        $maintenance = Maintenance::factory()->create([
            'name' => 'Broken <b>screen</b>',
            'start_date' => '2026-12-20', 'sent_at' => '2026-12-25',
            'responsible_party_id' => $sender->id,
        ]);

        $this->actingAs(User::factory()->editAssets()->create())
            ->get(route('maintenances.workshop-label', $maintenance))
            ->assertOk()
            ->assertSee([
                'ارسال به تعمیرگاه',
                '۱۴۰۵/۱۰/۰۴',
                'Broken <b>screen</b>',
                $maintenance->asset->asset_tag,
                $maintenance->asset->model->name,
                $maintenance->supplier->name,
                $sender->display_name,
                '021-555-0100',
            ]);
    }

    public function test_workshop_label_uses_the_chosen_paper_size()
    {
        $maintenance = Maintenance::factory()->create();
        $this->actingAs(User::factory()->editAssets()->create());

        foreach (['a5-landscape' => '210mm 148mm', 'a5-portrait' => '148mm 210mm', 'a6' => '148mm 105mm', 'legacy' => '210mm 297mm', 'unknown' => '210mm 148mm'] as $size => $paper) {
            $this->get(route('maintenances.workshop-label', ['maintenance' => $maintenance, 'size' => $size]))
                ->assertOk()
                ->assertSee('size: '.$paper, false);
        }
    }

    public function test_workshop_label_requires_asset_edit_permission()
    {
        $this->actingAs(User::factory()->viewAssets()->create())
            ->get(route('maintenances.workshop-label', Maintenance::factory()->create()))
            ->assertForbidden();
    }

    public function test_user_without_asset_view_permission_cannot_view_maintenance()
    {
        $maintenance = Maintenance::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('maintenances.show', $maintenance))
            ->assertForbidden();
    }

    public function test_user_without_asset_view_permission_cannot_view_maintenance_for_another_company_when_fmcs_enabled()
    {
        $this->settings->enableMultipleFullCompanySupport();

        [$companyA, $companyB] = Company::factory()->count(2)->create();

        $userInCompanyA = $companyA->users()->save(User::factory()->create());
        $maintenanceForCompanyB = Maintenance::factory()->create();
        $maintenanceForCompanyB->asset->update(['company_id' => $companyB->id]);

        $this->actingAs($userInCompanyA)
            ->get(route('maintenances.show', $maintenanceForCompanyB))
            ->assertRedirectToRoute('maintenances.index');
    }

    public function test_user_cannot_view_maintenance_for_another_company_when_fmcs_enabled()
    {
        $this->settings->enableMultipleFullCompanySupport();

        [$companyA, $companyB] = Company::factory()->count(2)->create();

        $userInCompanyA = $companyA->users()->save(User::factory()->editAssets()->make());
        $maintenanceForCompanyB = Maintenance::factory()->create();
        $maintenanceForCompanyB->asset->update(['company_id' => $companyB->id]);

        $this->actingAs($userInCompanyA)
            ->get(route('maintenances.show', $maintenanceForCompanyB))
            ->assertRedirectToRoute('maintenances.index');
    }
}
