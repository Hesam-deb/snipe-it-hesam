<?php

namespace Tests\Feature\Documents;

use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\Document;
use App\Models\DocumentTemplate;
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
        $template = DocumentTemplate::sole();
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

    public function test_print_preview_edits_everything_but_the_agreement_until_someone_signs(): void
    {
        $template = DocumentTemplate::sole();
        app(TemplateService::class)->publishVersion($template, ['eula_enabled' => true, 'eula_title' => 'Terms', 'eula_body' => 'I, {{user.name}}, will be nice.', 'eula_version' => '2'], $this->admin);
        [$one, $two] = Asset::factory()->count(2)->create()->all();
        $this->actingAs($this->admin)->post(route('hardware.bulkcheckout.store'), ['selected_assets' => [$one->id, $two->id], 'checkout_to_type' => 'user', 'assigned_user' => $this->employee->id]);
        $document = Document::sole();
        $item = $document->items()->where('item_id', $one->id)->sole();
        $url = route('documents.fields', $document);
        $pdf = $document->pdf_sha256;

        $page = $this->get(route('documents.web-print', $document))->assertOk()
            ->assertDontSee(trans('documents.general.preview_locked'))
            ->assertSee('data-edit="items['.$item->id.'][serial]"', false)
            ->assertSee(route('documents.pdf', ['document' => $document, 'inline' => 1]));
        $this->assertStringNotContainsString('data-edit', app(DocumentLayout::class)->terms($document));
        $this->assertStringNotContainsString('data-edit', app(DocumentLayout::class)->body($document, true));
        $this->assertStringContainsString('name="asset_ids[]"', $page->getContent());

        $page->assertSee('I, <bdi data-live="user.name">'.e($document->data['user.name']).'</bdi>, will be nice.', false);
        $this->assertStringNotContainsString('data-live', app(DocumentLayout::class)->body($document));

        $edit = ['from_preview' => 1, 'pick_assets' => 1, 'asset_ids' => [$one->id], 'person' => ['name' => 'Corrected <b>Name</b>'], 'items' => [$item->id => ['serial' => 'NEW-SERIAL', 'condition' => 'Small scratch on the lid, left side']]];
        $this->post($url, ['person' => ['username' => 'x']] + $edit)->assertSessionHasErrors('person');
        $this->post($url, ['items' => [$item->id => ['item_id' => 1]]] + $edit)->assertSessionHasErrors();
        $this->post($url, ['pick_assets' => 1])->assertSessionHasErrors('asset_ids');
        $this->post($url, $edit)->assertSessionHasNoErrors()->assertSessionMissing('error')->assertRedirect(route('documents.web-print', $document));

        $document = $document->fresh();
        $this->assertNotSame($pdf, $document->pdf_sha256);
        $this->assertSame([$one->id], $this->itemIds($document));
        $this->assertSame([$two->id], $this->itemIds(Document::latest('id')->first()));
        $html = app(DocumentLayout::class)->body($document);
        $this->assertStringContainsString('NEW-SERIAL', $html);
        $this->assertStringContainsString('I, Corrected &lt;b&gt;Name&lt;/b&gt;, will be nice.', $html);
        $this->assertSame('NEW-SERIAL', $document->data['asset.serial']);
        $this->assertNotSame('NEW-SERIAL', $one->fresh()->serial, 'The inventory record stays as it is.');
        $this->assertDatabaseHas('action_logs', ['item_type' => Document::class, 'item_id' => $document->id, 'action_type' => 'update']);

        $other = Document::latest('id')->first();
        $this->post($url, ['items' => [$other->items()->sole()->id => ['serial' => 'WRONG-DOCUMENT']]]);
        $this->assertNotSame('WRONG-DOCUMENT', $other->items()->sole()->serial);

        $this->sign($document);
        $this->get(route('documents.web-print', $document))->assertDontSee('data-edit="', false)->assertDontSee('id="document-edit"', false)->assertSee(trans('documents.general.preview_locked'));
        $this->post($url, ['person' => ['name' => 'Too late']])->assertSessionHas('error');
        $this->assertSame('Corrected <b>Name</b>', $document->fresh()->data['user.name']);
    }

    public function test_print_preview_can_swap_an_asset_for_another_one(): void
    {
        [$one, $two, $other] = Asset::factory()->count(3)->create()->all();
        $this->actingAs($this->admin)->post(route('hardware.bulkcheckout.store'), ['selected_assets' => [$one->id, $two->id], 'checkout_to_type' => 'user', 'assigned_user' => $this->employee->id]);
        $document = Document::sole();
        $item = $document->items()->where('item_id', $one->id)->sole();
        $url = route('documents.fields', $document);

        $this->post($url, ['swap' => [$item->id => $two->id]])->assertSessionHas('error', trans('documents.general.asset_twice'));
        $this->post($url, ['swap' => [$item->id => 999999]])->assertSessionHas('error');
        $this->assertEqualsCanonicalizing([$one->id, $two->id], $this->itemIds($document));

        // The ticked box still carries the old asset, and typed text wins over the copied value.
        $this->post($url, ['swap' => [$item->id => $other->id], 'items' => [$item->id => ['name' => 'Typed name']], 'pick_assets' => 1, 'asset_ids' => [$one->id]])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $item->refresh();
        $this->assertSame([$other->id], $this->itemIds($document));
        $this->assertSame([$other->serial, 'Typed name', $other->status->name], [$item->serial, $item->name, $item->status_name]);
        $this->assertSame($other->serial, $document->fresh()->data['asset.serial']);
    }

    public function test_dotted_lines_in_the_header_can_be_filled_in(): void
    {
        $text = "By: {{user.name}}\nDelivery time: ..........\nمکان تحویل: ..........";
        $template = DocumentTemplate::sole();
        $template->update(['header_config' => ['right_text' => $text]]);
        app(TemplateService::class)->publishVersion($template, ['eula_enabled' => true, 'eula_title' => 'Terms', 'eula_body' => 'Sign here: ..........', 'eula_version' => '2'], $this->admin);
        $this->employee->update(['last_name' => 'Dots.......']);
        $this->checkOut(Asset::factory()->create());
        $document = Document::sole();
        $layout = app(DocumentLayout::class);
        $this->assertSame(['Delivery time', 'مکان تحویل'], array_values($layout->emptyFields($document)));
        $this->assertSame(2, substr_count($layout->header($document), '>..........<'));
        $this->assertStringNotContainsString('data-edit', $layout->header($document, true));

        $page = $this->get(route('documents.web-print', $document))->assertOk();
        $page->assertSee('data-edit="fields[blank_right_text_0]"', false)->assertSee('data-edit="fields[blank_right_text_1]"', false)
            ->assertDontSee('blank_right_text_2');
        $this->post(route('documents.fields', $document), ['fields' => ['blank_right_text_1' => 'Room <5>', 'blank_right_text_9' => 'x']])->assertSessionMissing('error');
        $document->refresh();
        $header = $layout->header($document, true);
        $this->assertStringContainsString('Delivery time: <bdi>..........</bdi>', $header);
        $this->assertStringContainsString('مکان تحویل: <bdi>Room &lt;5&gt;</bdi>', $header);
        $this->assertArrayNotHasKey('field.blank_right_text_9', $document->data);
        $this->assertStringContainsString('Sign here: ..........', $layout->terms($document));
    }

    public function test_delivery_time_and_place_have_defaults_that_can_be_typed_over(): void
    {
        $template = DocumentTemplate::sole();
        $template->update(['header_config' => ['right_text' => "Time: {{document.time}}\nPlace: {{asset.default_location}}\nRoom: .........."]]);
        app(TemplateService::class)->publishVersion($template, [], $this->admin);
        $location = \App\Models\Location::factory()->create(['name' => 'Head <office>']);
        $this->travelTo(now()->setTime(9, 5));
        $this->checkOut(Asset::factory()->create(['rtd_location_id' => $location->id]));
        $document = Document::sole();
        $header = fn () => app(DocumentLayout::class)->header($document->refresh(), true);
        $this->assertStringContainsString('Time: <bdi>09:05</bdi>', $header());
        $this->assertStringContainsString('Place: <bdi>Head &lt;office&gt;</bdi>', $header());
        $this->assertSame(['Time', 'Place', 'Room'], array_values(app(DocumentLayout::class)->emptyFields($document)));

        // Looking does not change the document, printing does.
        $this->travelTo(now()->setTime(11, 30));
        $this->get(route('documents.web-print', $document))->assertOk()->assertSee('<bdi data-live="document.time">11:30</bdi>', false);
        $this->assertStringContainsString('09:05', $header());
        $this->post(route('documents.print-time', $document))->assertOk()->assertJson(['time' => '11:30']);
        $this->assertStringContainsString('11:30', $header());
        $this->travelTo(now()->setTime(12, 0));
        $this->get(route('documents.pdf', $document))->assertOk();
        $this->assertStringContainsString('12:00', $header());

        $this->post(route('documents.fields', $document), ['fields' => ['blank_time' => '08:15', 'blank_location' => 'Lobby']])->assertSessionMissing('error');
        $this->get(route('documents.pdf', $document))->assertOk();
        $this->assertStringContainsString('Time: <bdi>08:15</bdi>', $header());
        $this->assertStringContainsString('Place: <bdi>Lobby</bdi>', $header());

        $this->sign($document);
        $pdf = $document->refresh()->pdf_sha256;
        $this->travelTo(now()->setTime(15, 0));
        $this->get(route('documents.pdf', $document))->assertOk();
        $this->assertSame($pdf, $document->refresh()->pdf_sha256, 'A signed document never changes.');
        $this->actingAs($this->employee)->post(route('documents.print-time', $document))->assertForbidden();
    }

    public function test_documents_made_by_hand_know_which_assets_are_new(): void
    {
        $this->listInDocuments('separate');
        $signed = Asset::factory()->create();
        $this->checkOut($signed);
        $this->sign($old = Document::sole());
        // Assigned while creating the asset: no document was made, so it is still new to this person.
        $new = Asset::factory()->assignedToUser($this->employee)->create(['last_checkout' => now()]);

        $page = fn (Asset $asset) => $this->actingAs($this->admin)->get(route('hardware.show', $asset))->assertOk();
        $link = fn (array $query) => e(route('documents.create', $query));
        $page($new)->assertSee($link(['assigned_to_id' => $this->employee->id, 'asset_id' => $new->id]), false);
        $page(Asset::factory()->create())->assertDontSee(route('documents.create').'?', false);
        $this->get(route('users.show', $this->employee))->assertOk()->assertSee($link(['assigned_to_id' => $this->employee->id]), false);
        $this->get(route('documents.create', ['assigned_to_id' => $this->employee->id, 'asset_id' => $new->id]))->assertOk()->assertSee($this->employee->last_name);

        $rows = $this->getJson(route('documents.assigned-assets', $this->employee))->assertOk()->json();
        $this->assertEquals([$signed->id => $old->number, $new->id => null], array_column($rows, 'signed_on', 'id'));
        $this->actingAs(User::factory()->create())->getJson(route('documents.assigned-assets', $this->employee))->assertForbidden();

        $input = ['document_template_id' => DocumentTemplate::sole()->id, 'assigned_to_id' => $this->employee->id, 'asset_source' => 'all'];
        $marks = fn () => Document::latest('id')->first()->items->mapWithKeys(fn ($item) => [$item->item_id => $item->snapshot['is_new']])->all();
        $this->actingAs($this->admin)->post(route('documents.store'), $input)->assertSessionHasNoErrors();
        $this->assertEquals([$signed->id => false, $new->id => true], $marks());

        // Returned and received again: the old signature no longer counts.
        $signed->update(['last_checkout' => now()->addMinute()]);
        $this->post(route('documents.store'), $input)->assertSessionHasNoErrors();
        $this->assertEquals([$signed->id => true, $new->id => true], $marks());
    }

    public function test_another_system_can_print_the_form_of_an_asset(): void
    {
        $template = DocumentTemplate::sole();
        $template->update(['header_config' => ['right_text' => '{{current_user.name}} {{document.time}}']]);
        app(TemplateService::class)->publishVersion($template->fresh(), [], $this->admin);
        $print = fn (Asset $asset, string $by) => $this->actingAsForApi($this->admin)
            ->postJson(route('api.asset.handover-form', $asset), ['delivered_by' => $by]);

        $asset = Asset::factory()->create();
        $print($asset, 'Real Person')->assertOk()->assertStatusMessageIs('error');
        $this->assertSame(0, Document::count());

        $this->actingAsForApi($this->admin)->postJson(route('api.asset.checkout', $asset), ['checkout_to_type' => 'user', 'assigned_user' => $this->employee->id])->assertStatusMessageIs('success');
        $print($asset, 'Real Person')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $print($asset, 'Someone Else')->assertOk();
        $this->assertSame('Real Person', Document::sole()->data['current_user.name']);

        // Assigned without a form, such as while creating the asset: printing makes it.
        $bare = Asset::factory()->assignedToUser($this->employee)->create(['last_checkout' => now()]);
        $print($bare, 'Real Person')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame([$bare->id], $this->itemIds(Document::latest('id')->first()));

        // Signed forms are printed as they were signed.
        auth()->shouldUse('web');
        $this->sign($signed = Document::latest('id')->first());
        $hash = $signed->fresh()->pdf_sha256;
        $print($bare, 'Someone Else')->assertOk();
        $this->assertSame([2, $hash], [Document::count(), $signed->fresh()->pdf_sha256]);

        $this->actingAsForApi(User::factory()->create(['permissions' => '{"assets.view":"1","documents.download":"1"}']))
            ->postJson(route('api.asset.handover-form', $asset))->assertForbidden();
    }
}
