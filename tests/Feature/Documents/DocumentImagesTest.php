<?php

namespace Tests\Feature\Documents;

use App\Services\Documents\DocumentImages;
use App\Services\Documents\WorkshopLabelDesign;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentImagesTest extends TestCase
{
    public function test_stored_images_are_read_back_and_other_paths_are_refused(): void
    {
        Storage::fake('local');
        $images = app(DocumentImages::class);
        $stored = $images->store(UploadedFile::fake()->image('stamp.png'));

        $this->assertNotEmpty($images->bytes($stored));
        Storage::disk('local')->put('secret.png', 'x');
        $this->assertNull($images->bytes(['path' => 'secret.png']));
        $this->assertNull($images->bytes(['path' => 'private_uploads/document-images/../../secret.png']));
    }

    public function test_a6_portrait_uses_the_narrow_layout_and_new_fields_start_hidden(): void
    {
        $design = WorkshopLabelDesign::normalize([]);
        $this->assertSame(WorkshopLabelDesign::rows($design, 'a5-portrait'), WorkshopLabelDesign::rows($design, 'a6-portrait'));
        foreach ($design['fields'] as $field) {
            if (in_array($field['key'], ['department', 'location', 'supplier_address'], true)) {
                $this->assertFalse($field['visible']);
            }
        }
    }
}
