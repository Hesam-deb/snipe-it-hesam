<?php

namespace App\Http\Controllers\Documents;

use App\Http\Controllers\Controller;
use App\Http\Requests\WorkshopLabelDesignRequest;
use App\Models\DocumentTemplate;
use App\Models\Setting;
use App\Services\Documents\DocumentFonts;
use App\Services\Documents\WorkshopLabelDesign;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;

class WorkshopLabelDesignController extends Controller
{
    public function __construct(private DocumentFonts $fonts) {}

    public function edit(): View
    {
        $this->authorize('update', DocumentTemplate::class);
        $current = WorkshopLabelDesign::current();

        return view('documents.workshop-label.edit', [
            'design' => old('fields') ? WorkshopLabelDesign::normalize(['custom_font' => $current['custom_font']] + old()) : $current,
        ]);
    }

    public function preview(WorkshopLabelDesignRequest $request): View
    {
        $design = $this->design($request);
        $upload = $request->file('custom_font');
        $size = $request->string('size')->value();

        return view('maintenances.workshop-label', [
            'maintenance' => null,
            'design' => $design,
            'values' => WorkshopLabelDesign::sampleValues($design['language'], $design['date_type']),
            'font' => $upload && $design['font_family'] === 'custom' ? base64_encode($upload->getContent()) : $this->fonts->webFont($design),
            'size' => array_key_exists($size, WorkshopLabelDesign::SIZES) ? $size : $design['default_size'],
        ]);
    }

    public function update(WorkshopLabelDesignRequest $request): RedirectResponse
    {
        $design = $this->design($request);
        if ($request->hasFile('custom_font')) {
            $design['custom_font'] = $this->fonts->store($request->file('custom_font'));
        }

        return $this->save($design, 'saved');
    }

    /**
     * Restores the standard layout, but keeps the language, date type and font chosen for this site.
     */
    public function destroy(): RedirectResponse
    {
        $this->authorize('update', DocumentTemplate::class);
        $chosen = array_intersect_key(WorkshopLabelDesign::current(), array_flip(['language', 'date_type', 'font_family', 'custom_font']));

        return $this->save(WorkshopLabelDesign::normalize($chosen), 'reset_done');
    }

    /**
     * The stored font is taken from the saved design, never from the request.
     */
    private function design(WorkshopLabelDesignRequest $request): array
    {
        return WorkshopLabelDesign::normalize(['custom_font' => WorkshopLabelDesign::current()['custom_font']] + $request->validated());
    }

    private function save(array $design, string $message): RedirectResponse
    {
        $previous = $this->fonts->directory(WorkshopLabelDesign::current());
        $next = $this->fonts->directory($design);
        $settings = Setting::getSettings();
        $settings->workshop_label_design = json_encode($design, JSON_UNESCAPED_UNICODE);
        $saved = $settings->save();
        // A label font belongs to this design alone, so the one no longer in use can go.
        $unused = $saved ? $previous : $next;
        if ($previous !== $next && $unused) {
            Storage::disk('local')->deleteDirectory($unused);
        }
        if (! $saved) {
            return redirect()->back()->withInput($design)->withErrors($settings->getErrors());
        }

        return redirect()->route('documents.workshop-label.edit')->with('success', trans('documents.workshop.design.'.$message));
    }
}
