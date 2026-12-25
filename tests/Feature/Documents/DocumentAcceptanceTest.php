<?php

namespace Tests\Feature\Documents;

use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\Document;
use App\Models\User;
use App\Notifications\AcceptanceItemAcceptedNotification;
use App\Services\Documents\TemplateService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentAcceptanceTest extends TestCase
{
    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private User $admin;

    private User $employee;

    private Asset $asset;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        $this->settings->enableAlertEmail()->enableAdminCC();
        $this->admin = User::factory()->superuser()->create();
        $this->employee = User::factory()->create();
        $this->asset = Asset::factory()->create();
        $this->asset->model->category->update(['require_acceptance' => 1, 'use_default_eula' => 0, 'eula_text' => 'Category rules']);
    }

    /** Checks the asset out through the real page, which creates the request and the document. */
    private function checkOut(bool $terms = true): array
    {
        $templates = app(TemplateService::class);
        $template = $templates->create(['name' => 'Handover', 'type' => 'checkout', 'language' => 'en', 'body' => 'Issued.'], $this->admin);
        $templates->publishVersion($template, $terms ? ['eula_enabled' => true, 'eula_title' => 'Terms', 'eula_body' => 'Be nice.', 'eula_version' => '1'] : [], $this->admin);
        $this->actingAs($this->admin)->post(route('hardware.checkout.store', $this->asset), ['checkout_to_type' => 'user', 'assigned_user' => $this->employee->id]);

        return [CheckoutAcceptance::sole(), Document::sole()];
    }

    private function signOnPaper(Document $document, string $role): void
    {
        $this->actingAs($this->admin)->post(route('documents.sign', $document), ['role' => $role, 'method' => 'printed'])->assertSessionMissing('error');
    }

    public function test_signing_the_document_accepts_the_item_once(): void
    {
        [$acceptance, $document] = $this->checkOut();

        $this->actingAs($this->employee)->post(route('documents.sign', $document), ['role' => 'employee', 'method' => 'digital', 'signature' => self::PNG, 'agree_terms' => 1])
            ->assertSessionMissing('error');
        $this->assertTrue($acceptance->fresh()->isPending(), 'The IT signature is still missing.');

        $this->signOnPaper($document, 'it_representative');

        $acceptance->refresh();
        $this->assertNotNull($acceptance->accepted_at);
        $this->assertStringContainsString('Be nice.', $acceptance->stored_eula);
        $this->assertSame(Storage::get($document->fresh()->pdf_path), Storage::get('private_uploads/eula-pdfs/'.$acceptance->stored_eula_file));
        $this->assertDatabaseHas('action_logs', ['action_type' => 'accepted', 'item_type' => Asset::class, 'item_id' => $this->asset->id, 'target_id' => $this->employee->id, 'filename' => $acceptance->stored_eula_file]);
        Notification::assertSentTimes(AcceptanceItemAcceptedNotification::class, 1);
    }

    public function test_paper_signatures_accept_the_item(): void
    {
        [$acceptance, $document] = $this->checkOut();
        $this->signOnPaper($document, 'employee');
        $this->signOnPaper($document, 'it_representative');
        $this->assertNotNull($acceptance->fresh()->accepted_at);
    }

    public function test_a_document_without_terms_does_not_accept_a_eula(): void
    {
        [$acceptance, $document] = $this->checkOut(terms: false);
        $this->actingAs($this->employee)->get(route('account.accept.item', $acceptance))->assertSee('Category rules')->assertSee('id="accepted"', false);
        $this->signOnPaper($document, 'employee');
        $this->signOnPaper($document, 'it_representative');
        $this->assertTrue($acceptance->fresh()->isPending());
    }

    public function test_a_later_checkout_and_other_people_are_left_alone(): void
    {
        [$acceptance, $document] = $this->checkOut();
        $later = CheckoutAcceptance::factory()->pending()->create(['checkoutable_id' => $this->asset->id, 'assigned_to_id' => $this->employee->id, 'created_at' => now()->addDay()]);
        $other = CheckoutAcceptance::factory()->pending()->create(['checkoutable_id' => $this->asset->id]);
        $this->signOnPaper($document, 'employee');
        $this->signOnPaper($document, 'it_representative');
        $this->assertFalse($acceptance->fresh()->isPending());
        $this->assertTrue($later->fresh()->isPending());
        $this->assertTrue($other->fresh()->isPending());
    }

    public function test_the_accept_page_leads_to_the_document_and_can_still_decline(): void
    {
        [$acceptance, $document] = $this->checkOut();
        $page = route('account.accept.item', $acceptance);

        $this->actingAs($this->employee)->get($page)->assertOk()
            ->assertSee(route('documents.show', $document))->assertDontSee('id="accepted"', false)->assertSee('id="declined"', false);
        $this->post($page, ['asset_acceptance' => 'accepted'])->assertRedirect(route('documents.show', $document));
        $this->assertTrue($acceptance->fresh()->isPending());

        $this->post($page, ['asset_acceptance' => 'declined', 'note' => 'Never got it']);
        $this->assertNotNull($acceptance->fresh()->declined_at);

        $this->signOnPaper($document, 'employee');
        $this->signOnPaper($document, 'it_representative');
        $this->assertNull($acceptance->fresh()->accepted_at);
    }
}
