<?php

namespace Tests\Feature\Documents;

use App\Models\Maintenance;
use App\Models\Setting;
use App\Models\User;
use App\Services\Documents\WorkshopLabelDesign;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function workshopLabelDesign(array $changes = [], array $fieldChanges = []): array
{
    $design = array_merge(WorkshopLabelDesign::normalize([]), $changes);
    foreach ($design['fields'] as $index => $field) {
        $design['fields'][$index] = array_merge($field, $fieldChanges[$field['key']] ?? []);
    }

    return $design;
}

function workshopLabelDesigner(): User
{
    return User::factory()->create(['permissions' => '{"document_templates.edit":"1"}']);
}

test('page renders', function () {
    $this->actingAs(workshopLabelDesigner())
        ->get(route('documents.workshop-label.edit'))
        ->assertOk()
        ->assertSee(trans('documents.workshop.design.heading'));
});

test('requires permission', function (string $method, string $route) {
    $this->actingAs(User::factory()->editAssets()->create())
        ->{$method}(route($route), workshopLabelDesign())
        ->assertForbidden();

    expect(Setting::first()->workshop_label_design)->toBeNull();
})->with([
    'edit' => ['get', 'documents.workshop-label.edit'],
    'preview' => ['post', 'documents.workshop-label.preview'],
    'update' => ['put', 'documents.workshop-label.update'],
    'reset' => ['delete', 'documents.workshop-label.destroy'],
]);

test('a saved design changes the printed label but not the legacy form', function () {
    $maintenance = Maintenance::factory()->create();
    $design = workshopLabelDesign(['title' => 'To <repair>', 'language' => 'en-US', 'default_size' => 'a6', 'color' => '#aa00bb'], [
        'model' => ['visible' => false],
        'asset_tag' => ['label' => 'Inventory code'],
        'serial' => ['visible' => true],
    ]);
    $design['fields'] = array_reverse($design['fields']);
    $design['fields'][] = ['key' => 'custom_1', 'label' => 'Workshop stamp', 'width' => 'full', 'visible' => true, 'large' => false, 'tall' => true];

    $this->actingAs(User::factory()->superuser()->create())
        ->put(route('documents.workshop-label.update'), $design)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('documents.workshop-label.edit'));

    $this->get(route('maintenances.workshop-label', $maintenance))
        ->assertOk()
        ->assertSee('size: 148mm 105mm', false)
        ->assertSee('#aa00bb')
        ->assertSeeInOrder(['To &lt;repair&gt;', 'data-field="serial"', 'data-field="fault"', 'Inventory code', 'Workshop stamp'], false)
        ->assertDontSee('data-field="model"', false);

    $this->get(route('maintenances.workshop-label', ['maintenance' => $maintenance, 'size' => 'legacy']))
        ->assertOk()
        ->assertSee('ارسال به تعمیرگاه')
        ->assertSee('data-field="model"', false)
        ->assertDontSee('Workshop stamp');
});

test('a bad design is rejected and nothing is saved', function (array $changes, string $error) {
    $this->actingAs(workshopLabelDesigner())
        ->from(route('documents.workshop-label.edit'))
        ->put(route('documents.workshop-label.update'), array_merge(workshopLabelDesign(), $changes))
        ->assertSessionHasErrors($error);

    expect(Setting::first()->workshop_label_design)->toBeNull();
    $this->get(route('documents.workshop-label.edit'))->assertOk();
})->with([
    'css in the color' => [['color' => 'red;}body{display:none'], 'color'],
    'text too large' => [['text_scale' => 500], 'text_scale'],
    'unknown field' => [['fields' => [['key' => 'password', 'width' => 'full', 'visible' => 1, 'large' => 0, 'tall' => 0]]], 'fields.0.key'],
    'nothing visible' => [['fields' => [['key' => 'model', 'width' => 'full', 'visible' => 0, 'large' => 0, 'tall' => 0]]], 'fields'],
    'extra box without a name' => [['fields' => [['key' => 'custom_1', 'width' => 'full', 'visible' => 1, 'large' => 0, 'tall' => 0]]], 'fields'],
    'malformed fields' => [['fields' => ['x', ['key' => ['y']]]], 'fields.0.key'],
]);

test('preview shows the unsaved design with sample data', function () {
    $this->actingAs(workshopLabelDesigner())
        ->post(route('documents.workshop-label.preview'), workshopLabelDesign(['title' => 'Draft title']) + ['size' => 'a5-portrait'])
        ->assertOk()
        ->assertSee(['Draft title', 'IT-01234'])
        ->assertSee('size: 148mm 210mm', false)
        ->assertDontSee('storageKey', false);

    expect(Setting::first()->workshop_label_design)->toBeNull();
});

test('preview explains what is wrong with a design', function () {
    $this->actingAs(workshopLabelDesigner())
        ->post(route('documents.workshop-label.preview'), workshopLabelDesign(['text_scale' => 500]), ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonStructure(['messages' => ['text_scale']]);
});

test('label language and date type are separate choices', function (array $design, string $expected) {
    $this->settings->set(['date_display_format' => 'Y-m-d', 'workshop_label_design' => $design === [] ? null : json_encode($design)]);
    $maintenance = Maintenance::factory()->create(['start_date' => '2026-12-20', 'sent_at' => '2026-12-25']);

    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('maintenances.workshop-label', $maintenance))
        ->assertOk()
        ->assertSee('<bdi data-field="sent_at">'.$expected.'</bdi>', false);
})->with([
    'standard on an English site' => [[], '2026-12-25'],
    'English and Jalali' => [['language' => 'en-US', 'date_type' => 'jalali'], '1405/10/04'],
    'English and both' => [['language' => 'en-US', 'date_type' => 'both'], '2026-12-25 – 1405/10/04'],
    'Persian and Gregorian' => [['language' => 'fa-IR', 'date_type' => 'gregorian'], '۲۰۲۶/۱۲/۲۵'],
    'Persian standard' => [['language' => 'fa-IR'], '۱۴۰۵/۱۰/۰۴'],
]);

test('an uploaded font is used, kept by later edits, and removed when replaced', function () {
    Storage::fake('local');
    $font = fn (string $name) => UploadedFile::fake()->createWithContent($name, gzuncompress(file_get_contents(base_path('vendor/tecnickcom/tcpdf/fonts/dejavusans.z'))));
    $this->actingAs(workshopLabelDesigner());
    $save = fn (array $changes) => $this->put(route('documents.workshop-label.update'), workshopLabelDesign($changes));

    $save(['font_family' => 'custom'])->assertSessionHasErrors('custom_font');
    $save(['font_family' => 'custom', 'custom_font' => UploadedFile::fake()->createWithContent('bad.ttf', 'not a font')])->assertSessionHasErrors('custom_font');
    expect(Setting::first()->workshop_label_design)->toBeNull();

    $save(['font_family' => 'custom', 'custom_font' => $font('first.ttf')])->assertSessionHasNoErrors();
    $first = WorkshopLabelDesign::current()['custom_font'];
    expect($first['name'])->toBe('first.ttf');

    $save(['font_family' => 'custom', 'title' => 'Later edit'])->assertSessionHasNoErrors();
    expect(WorkshopLabelDesign::current()['custom_font'])->toBe($first);
    $this->post(route('documents.workshop-label.preview'), workshopLabelDesign(['font_family' => 'custom']))->assertSee('data:font/ttf;base64,', false);

    $save(['font_family' => 'custom', 'custom_font' => $font('second.ttf')])->assertSessionHasNoErrors();
    Storage::disk('local')->assertMissing($first['directory'].'/custom.ttf');
    Storage::disk('local')->assertExists(WorkshopLabelDesign::current()['custom_font']['directory'].'/custom.ttf');
});

test('reset brings back the standard design but keeps language and date type', function () {
    $this->settings->set(['workshop_label_design' => json_encode(['title' => 'Old', 'language' => 'fa-IR', 'date_type' => 'both'])]);

    $this->actingAs(workshopLabelDesigner())
        ->delete(route('documents.workshop-label.destroy'))
        ->assertRedirect(route('documents.workshop-label.edit'));

    expect(json_decode(Setting::first()->workshop_label_design, true))->toBe(WorkshopLabelDesign::normalize(['language' => 'fa-IR', 'date_type' => 'both']));
});

test('rows fill the paper width and wrap on portrait paper', function () {
    $keys = fn (string $size) => array_map(fn (array $row) => array_column($row['cells'], 'key'), WorkshopLabelDesign::rows(WorkshopLabelDesign::normalize([]), $size));

    expect($keys('a5-landscape'))->toBe([['asset_tag', 'model', 'belongs_to'], ['sent_to', 'sent_at', 'sender', 'contact_phone'], ['fault', 'workshop_notes']])
        ->and($keys('a5-portrait'))->toBe([['asset_tag', 'model', 'belongs_to'], ['sent_to', 'sent_at'], ['sender', 'contact_phone'], ['fault'], ['workshop_notes']]);
});

test('standard names are shown as text but only changed names are stored', function () {
    $this->actingAs(workshopLabelDesigner());
    $design = workshopLabelDesign(['language' => 'fa-IR', 'title' => 'ارسال به تعمیرگاه'], ['model' => ['label' => 'مدل'], 'serial' => ['label' => 'Model']]);

    $this->put(route('documents.workshop-label.update'), $design)->assertSessionHasNoErrors();

    $saved = WorkshopLabelDesign::current();
    expect($saved['title'])->toBeNull()
        ->and(array_column($saved['fields'], 'label', 'key'))->toMatchArray(['model' => null, 'serial' => 'Model']);
    $this->get(route('documents.workshop-label.edit'))->assertSee('value="مدل"', false)->assertSee('value="ارسال به تعمیرگاه"', false);
});

test('an A4 sheet holds four A6 labels to cut apart', function (string $size, string $paper) {
    $html = $this->actingAs(User::factory()->superuser()->create())
        ->get(route('maintenances.workshop-label', ['maintenance' => Maintenance::factory()->create(), 'size' => $size]))
        ->assertOk()
        ->assertSee('size: '.$paper.'; margin: 0mm', false)
        ->getContent();

    expect(substr_count($html, '<section class="label">'))->toBe(4)
        ->and(substr_count($html, 'data-field="label-model"'))->toBe(4);
})->with([
    'landscape' => ['a4-a6', '297mm 210mm'],
    'portrait' => ['a4-a6-portrait', '210mm 297mm'],
]);
