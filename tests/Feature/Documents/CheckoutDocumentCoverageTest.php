<?php

namespace Tests\Feature\Documents;

use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\Document;
use App\Models\PredefinedKit;
use App\Models\User;
use App\Services\Documents\DocumentLayout;
use App\Services\Documents\TemplateService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CheckoutDocumentCoverageTest extends TestCase
{
    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private User $admin;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        $this->admin = User::factory()->superuser()->create();
        $this->employee = User::factory()->create();
        $templates = app(TemplateService::class);
        $template = $templates->create(['name' => 'Handover', 'type' => 'checkout', 'language' => 'en', 'body' => 'Issued.'], $this->admin);
        $templates->publishVersion($template, ['eula_enabled' => true, 'eula_title' => 'Terms', 'eula_body' => 'Be nice.', 'eula_version' => '1'], $this->admin);
    }

    private function listInDocuments(string $mode): void
    {
        $this->settings->set(['checkout_document_assets' => $mode]);
    }

    private function checkOut(Asset $asset, array $extra = [])
    {
        return $this->actingAs($this->admin)->post(route('hardware.checkout.store', $asset), ['checkout_to_type' => 'user', 'assigned_user' => $this->employee->id] + $extra);
    }

    private function sign(Document $document): void
    {
        foreach (['employee', 'it_representative'] as $role) {
            $this->actingAs($this->admin)->post(route('documents.sign', $document), ['role' => $role, 'method' => 'printed'])->assertSessionMissing('error');
        }
        $this->assertTrue($document->fresh()->isSigned());
    }

    private function itemIds(Document $document): array
    {
        return $document->items()->orderBy('id')->pluck('item_id')->all();
    }

    public function test_bulk_checkout_creates_one_document_for_all_assets(): void
    {
        $assets = Asset::factory()->count(2)->create();
        $this->actingAs($this->admin)->post(route('hardware.bulkcheckout.store'), [
            'selected_assets' => $assets->modelKeys(), 'checkout_to_type' => 'user', 'assigned_user' => $this->employee->id,
        ])->assertSessionHasNoErrors();

        $document = Document::sole();
        $this->assertEqualsCanonicalizing($assets->modelKeys(), $this->itemIds($document));
        $this->assertSame(Document::STATUS_PENDING_SIGNATURE, $document->status);
        $this->assertNotNull($document->checkout_log_id);
    }

    public function test_api_checkout_creates_a_document(): void
    {
        $asset = Asset::factory()->create();
        $this->actingAsForApi($this->admin)->postJson(route('api.asset.checkout', $asset), [
            'checkout_to_type' => 'user', 'assigned_user' => $this->employee->id,
        ])->assertOk()->assertStatusMessageIs('success');

        $this->assertSame([$asset->id], $this->itemIds(Document::sole()));
    }

    public function test_kit_checkout_creates_a_document(): void
    {
        $asset = Asset::factory()->create();
        $kit = PredefinedKit::factory()->create();
        $kit->models()->attach($asset->model_id, ['quantity' => 1]);
        $this->actingAs($this->admin)->post(route('kits.checkout.store', $kit), ['user_id' => $this->employee->id]);

        $this->assertSame([$asset->id], $this->itemIds(Document::sole()));
    }

    public function test_a_category_can_skip_documents(): void
    {
        $asset = Asset::factory()->create();
        $asset->model->category->update(['require_document' => 0]);
        $this->checkOut($asset);

        $this->assertNotNull($asset->fresh()->assigned_to);
        $this->assertSame(0, Document::count());
    }

    public function test_the_document_can_list_old_and_new_assets_in_groups(): void
    {
        $this->listInDocuments('separate');
        [$old, $new] = Asset::factory()->count(2)->create()->all();
        $this->checkOut($old);
        $this->checkOut($new);

        [$first, $second] = Document::orderBy('id')->get()->all();
        $this->assertSame([$new->id, $old->id], $this->itemIds($second));
        $this->assertStringContainsString($second->number, $first->cancel_reason, 'The unsigned older document asks for nothing extra.');
        $html = app(DocumentLayout::class)->body($second);
        $this->assertLessThan(strpos($html, 'Equipment already held'), strpos($html, $new->asset_tag));
        $this->assertGreaterThan(strpos($html, 'Equipment already held'), strpos($html, $old->asset_tag));
    }

    public function test_a_signed_document_expires_when_a_newer_one_covers_it(): void
    {
        $this->listInDocuments('all');
        [$one, $two] = Asset::factory()->count(2)->create()->all();
        $this->checkOut($one);
        $old = Document::sole();
        $this->sign($old);
        $pdf = $old->fresh()->pdf_path;
        $this->checkOut($two);
        $new = Document::latest('id')->first();
        $this->assertNull($old->fresh()->replaced_by_id, 'An unsigned document replaces nothing.');
        $this->sign($new);

        $this->assertSame($new->id, (int) $old->fresh()->replaced_by_id);
        $this->assertTrue($old->fresh()->isSigned());
        $this->assertSame($pdf, $old->fresh()->pdf_path);
        $this->assertNull($new->fresh()->replaced_by_id);
        $this->get(route('documents.show', $old))->assertOk()->assertSee($new->number);
    }

    public function test_a_signed_document_stays_valid_while_it_alone_covers_an_asset(): void
    {
        [$one, $two, $three] = Asset::factory()->count(3)->create()->all();
        $this->checkOut($one);
        $old = Document::sole();
        $this->sign($old);
        $this->checkOut($two);
        $this->sign(Document::latest('id')->first());
        $this->assertNull($old->fresh()->replaced_by_id);

        $one->fresh()->forceFill(['assigned_to' => null, 'assigned_type' => null])->saveQuietly();
        $this->checkOut($three);
        $this->sign(Document::latest('id')->first());
        $this->assertNotNull($old->fresh()->replaced_by_id, 'The asset was returned, so nothing is left to cover.');
    }

    public function test_the_employee_can_sign_for_some_of_the_assets(): void
    {
        [$mine, $other] = Asset::factory()->count(2)->create()->all();
        foreach ([$mine, $other] as $asset) {
            $asset->model->category->update(['require_acceptance' => 1]);
        }
        $this->actingAs($this->admin)->post(route('hardware.bulkcheckout.store'), [
            'selected_assets' => [$mine->id, $other->id], 'checkout_to_type' => 'user', 'assigned_user' => $this->employee->id,
        ]);
        $document = Document::sole();
        $sign = ['role' => 'employee', 'method' => 'digital', 'signature' => self::PNG, 'agree_terms' => 1, 'pick_assets' => 1];

        $this->actingAs($this->employee)->get(route('documents.show', $document))->assertSee('name="asset_ids[]"', false);
        $this->post(route('documents.sign', $document), $sign)->assertSessionHasErrors('asset_ids');
        $this->post(route('documents.sign', $document), $sign + ['asset_ids' => [999999]])->assertSessionHas('error');
        $this->assertSame(1, Document::count());

        $this->post(route('documents.sign', $document), $sign + ['asset_ids' => [$mine->id]])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $rest = Document::latest('id')->first();
        $this->assertSame([$mine->id], $this->itemIds($document));
        $this->assertSame([$other->id], $this->itemIds($rest));
        $this->assertSame(Document::STATUS_PENDING_SIGNATURE, $rest->status);
        $this->assertSame($rest->number, $rest->data['document.number']);
        $this->assertSame($other->asset_tag, $rest->data['asset.asset_tag']);
        $this->assertSame(0, $rest->signatures()->count());

        $this->actingAs($this->admin)->post(route('documents.sign', $document), ['role' => 'it_representative', 'method' => 'printed']);
        $this->assertSame([$other->id], CheckoutAcceptance::pending()->pluck('checkoutable_id')->all());
    }

    public function test_sign_in_place_opens_the_document_and_signs_as_the_employee(): void
    {
        $clerk = User::factory()->checkoutAssets()->viewAssets()->create();
        $asset = Asset::factory()->create();
        $data = ['checkout_to_type' => 'user', 'assigned_user' => $this->employee->id];
        $sign = ['role' => 'employee', 'method' => 'digital', 'signature' => self::PNG, 'agree_terms' => 1];

        $this->actingAs($clerk)->post(route('hardware.checkout.store', $asset), $data + ['sign_in_place' => 1])
            ->assertRedirect(route('documents.show', $document = Document::sole()));
        $this->get(route('documents.show', $document))->assertOk()->assertSee('Hand this screen to');
        $this->post(route('documents.sign', $document), ['role' => 'it_representative'] + $sign)->assertForbidden();
        $this->post(route('documents.sign', $document), $sign)->assertSessionMissing('error');
        $signature = $document->signatures()->sole();
        $this->assertSame($this->employee->id, (int) $signature->signer_user_id);
        $this->assertSame($clerk->id, $signature->metadata['recorded_by']);

        $this->flushSession();
        $this->actingAs($clerk)->post(route('hardware.checkout.store', Asset::factory()->create()), $data);
        $this->post(route('documents.sign', Document::latest('id')->first()), $sign)->assertForbidden();
    }

    public function test_print_page_can_print_some_of_the_assets(): void
    {
        [$one] = Asset::factory()->count(2)->assignedToUser($this->employee)->create()->all();
        $version = app(\App\Services\Documents\DocumentService::class)->latestVersionForType('checkout');
        $this->actingAs($this->admin)->get(route('users.print', $this->employee))->assertOk()->assertSee('name="asset_ids[]"', false);
        $this->post(route('documents.print'), ['source_type' => 'user', 'source_id' => $this->employee->id, 'document_template_version_id' => $version->id, 'pick_assets' => 1, 'asset_ids' => [$one->id]]);
        $this->assertSame([$one->id], $this->itemIds(Document::sole()));
    }

    public function test_logo_height_never_reaches_the_document_text(): void
    {
        Storage::fake('public')->put('logo.png', base64_decode(substr(self::PNG, 22)));
        $this->settings->set(['logo' => 'logo.png']);
        $this->checkOut(Asset::factory()->create());
        $document = Document::sole();
        $header = function (array $config) use ($document): string {
            $document->templateVersion->snapshot = ['header_config' => $config] + $document->templateVersion->snapshot;

            return app(DocumentLayout::class)->header($document, true);
        };
        $this->assertStringContainsString('height="56"', $header(['show_company' => false, 'margin_top' => 36]));
        $this->assertStringContainsString('height="25"', $header(['show_company' => false, 'margin_top' => 20, 'logo_height' => 150]));
    }

    public function test_form_fields_fill_themselves_or_are_filled_in_before_signing(): void
    {
        $field = ['width' => 'half', 'large' => 0, 'tall' => 0];
        $form = [
            'name' => 'With fields', 'type' => 'checkout', 'language' => 'en', 'active' => 1, 'publish' => 1,
            'eula_enabled' => 1, 'eula_title' => 'Terms', 'eula_body' => 'Be nice.', 'eula_version' => '1',
            'header_config' => ['color' => '#112233', 'fields' => [
                'custom_1' => ['key' => 'custom_1', 'label' => 'Serial', 'source' => 'asset.serial'] + $field,
                'custom_2' => ['key' => 'custom_2', 'label' => 'Place', 'source' => ''] + $field,
            ]],
        ];
        $template = \App\Models\DocumentTemplate::sole();
        $url = route('documents.templates.update', $template);
        $bad = $form;
        $bad['header_config']['fields']['custom_1']['source'] = 'user.password';
        $this->actingAs($this->admin)->post($url, $bad)->assertSessionHasErrors('header_config.fields.custom_1.source');
        $this->post($url, $form)->assertSessionHasNoErrors();
        $this->get(route('documents.templates.edit', $template))->assertOk()->assertSee('value="Place"', false);

        $asset = Asset::factory()->create();
        $this->checkOut($asset);
        $document = Document::sole();
        $this->get(route('documents.show', $document))->assertSee('name="fields[custom_2]"', false)->assertDontSee('name="fields[custom_1]"', false);
        $pdf = $document->pdf_sha256;
        $this->post(route('documents.fields', $document), ['fields' => ['custom_2' => 'Room <5>', 'custom_1' => 'fake']])->assertSessionMissing('error');
        $document->refresh();
        $this->assertNotSame($pdf, $document->pdf_sha256);
        $html = app(DocumentLayout::class)->body($document);
        $this->assertStringContainsString($asset->serial, $html);
        $this->assertStringContainsString('Room &lt;5&gt;', $html);
        $this->assertStringContainsString('#112233', $html);
        $this->assertStringNotContainsString('fake', $html);

        $this->actingAs($this->employee)->post(route('documents.fields', $document), ['fields' => ['custom_2' => 'x']])->assertForbidden();
        $this->sign($document);
        $this->post(route('documents.fields', $document), ['fields' => ['custom_2' => 'Changed']])->assertSessionHas('error');
        $this->assertSame('Room <5>', $document->fresh()->data['field.custom_2']);
    }
}
