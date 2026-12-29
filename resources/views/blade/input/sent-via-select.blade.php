@props(['selected' => null, 'required' => false])

<x-form.row
    :label="trans('documents.workshop.sent_via')"
    name="sent_via"
    :help_text="trans('documents.workshop.sent_via_help')"
    input_div_class="col-md-6"
>
    <x-slot:input>
        @php
            // The saved value stays selectable after it is removed from the settings.
            $sentViaOptions = array_unique(array_filter([...array_map('trim', explode("\n", (string) $snipeSettings->maintenance_sent_via_options)), $selected]));
        @endphp
        <x-input.select
            name="sent_via"
            id="sent_via"
            :options="array_combine($sentViaOptions, $sentViaOptions)"
            :selected="$selected"
            :includeEmpty="true"
            :required="$required"
            data-tags="true"
            data-allow-clear="true"
            data-maximum-input-length="100"
            data-placeholder="{{ trans('documents.workshop.sent_via') }}"
            aria-label="{{ trans('documents.workshop.sent_via') }}"
            style="width: 100%;"
        />
    </x-slot:input>
</x-form.row>
