{{-- One macro on the settings page. $i is its number in the form, $macro a stored macro or the rejected input of this form. --}}
@php
    $macro += \App\Services\AssetMacros::BLANK;
    $maintenance = $macro['maintenance'] ?? ($macro['complete'] ? 'complete' : ($macro['maintenance_type_id'] ? 'open' : 'none'));
    $problems = is_int($i) ? \Illuminate\Support\Arr::flatten($errors->get("macros.$i.*")) : [];
    $id = "macro-$i-";
    $name = "macros[$i]";
@endphp
<div class="box box-default macro-card">
    <details @if (! is_int($i) || $problems) open @endif>
        <summary>
            <span class="macro-button btn btn-sm btn-{{ $macro['color'] }}"><x-icon type="maintenances" class="fa-fw"/> <bdi>{{ $macro['name'] }}</bdi></span>
            <span class="macro-steps"></span>
        </summary>
        <div class="box-body">
            @if ($problems)
                <div class="alert alert-danger" role="alert">
                    @foreach (array_unique($problems) as $problem)<div>{{ $problem }}</div>@endforeach
                </div>
            @endif
            <fieldset>
                <legend>{{ trans('macros.button') }}</legend>
                <div class="row">
                    <div class="form-group col-sm-6">
                        <label for="{{ $id }}name">{{ trans('macros.name') }}</label>
                        <input id="{{ $id }}name" class="form-control" type="text" dir="auto" maxlength="60" required name="{{ $name }}[name]" value="{{ $macro['name'] }}" data-field="name">
                    </div>
                    <div class="form-group col-sm-6 macro-colors" role="radiogroup" aria-label="{{ trans('macros.color') }}">
                        <label style="display: block">{{ trans('macros.color') }}</label>
                        @foreach (\App\Services\AssetMacros::COLORS as $color)
                            <label class="btn btn-sm btn-{{ $color }}"><input type="radio" name="{{ $name }}[color]" value="{{ $color }}" data-color aria-label="{{ trans('macros.colors.'.$color) }}" @checked($macro['color'] === $color)></label>
                        @endforeach
                    </div>
                    <div class="form-group col-sm-12">
                        <label for="{{ $id }}categories">{{ trans('macros.categories') }}</label>
                        <select id="{{ $id }}categories" class="select2" multiple name="{{ $name }}[category_ids][]" data-placeholder="{{ trans('macros.all_categories') }}" style="width: 100%">
                            @foreach ($options['categories'] as $value => $text)
                                <option value="{{ $value }}" @selected(in_array($value, (array) $macro['category_ids']))>{{ $text }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </fieldset>
            <fieldset>
                <legend>{{ trans('macros.steps') }}</legend>
                <div class="form-group">
                    <input type="hidden" name="{{ $name }}[checkin]" value="0">
                    <label class="form-control">
                        <input type="checkbox" name="{{ $name }}[checkin]" value="1" data-field="checkin" data-step="{{ trans('macros.checkin') }}" @checked($macro['checkin'])>
                        {{ trans('macros.checkin_help') }}
                    </label>
                </div>
                <div class="row">
                    @foreach (['location' => 'locations', 'status' => 'statuses'] as $field => $list)
                        <div class="form-group col-sm-4">
                            <label for="{{ $id.$field }}">{{ trans('macros.'.$field) }}</label>
                            <select id="{{ $id.$field }}" class="form-control" name="{{ $name }}[{{ $field }}_id]" data-field="{{ $field }}">
                                <option value="">{{ trans('macros.none') }}</option>
                                @foreach ($options[$list] as $value => $text)
                                    <option value="{{ $value }}" @selected($macro[$field.'_id'] == $value)>{{ $text }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    <div class="form-group col-sm-4">
                        <label for="{{ $id }}maintenance">{{ trans('macros.maintenance') }}</label>
                        <select id="{{ $id }}maintenance" class="form-control" name="{{ $name }}[maintenance]" data-field="maintenance">
                            @foreach (['none' => 'none', 'open' => 'will_open', 'complete' => 'will_complete'] as $value => $text)
                                <option value="{{ $value }}" @selected($maintenance === $value)>{{ trans('macros.'.$text) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </fieldset>
            <fieldset class="macro-opens">
                <legend>{{ trans('macros.new_maintenance') }}</legend>
                <div class="row">
                    @foreach (['type' => ['maintenance_type_id', 'types'], 'supplier' => ['supplier_id', 'suppliers']] as $field => [$key, $list])
                        <div class="form-group col-sm-4">
                            <label for="{{ $id.$field }}">{{ trans('macros.'.$field) }}</label>
                            <select id="{{ $id.$field }}" class="form-control" name="{{ $name }}[{{ $key }}]" data-field="{{ $field }}">
                                <option value="">{{ trans('macros.not_chosen') }}</option>
                                @foreach ($options[$list] as $value => $text)
                                    <option value="{{ $value }}" @selected($macro[$key] == $value)>{{ $text }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    <div class="form-group col-sm-4">
                        <label for="{{ $id }}after">{{ trans('macros.after') }}</label>
                        <select id="{{ $id }}after" class="form-control" name="{{ $name }}[after]">
                            @foreach (\App\Services\AssetMacros::AFTER as $value)
                                <option value="{{ $value }}" @selected($macro['after'] === $value)>{{ trans('macros.after_'.$value) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <p class="help-block">{{ trans('macros.ask_help') }}</p>
                <div class="row">
                    @foreach (['notes' => 'macros.fault_notes', 'supplier_id' => 'documents.workshop.sent_to', 'sent_at' => 'documents.workshop.sent_at', 'sent_via' => 'documents.workshop.sent_via'] as $question => $text)
                        <div class="form-group col-sm-3">
                            <label for="{{ $id }}ask-{{ $question }}">{{ trans($text) }}</label>
                            <select id="{{ $id }}ask-{{ $question }}" class="form-control" name="{{ $name }}[ask][{{ $question }}]">
                                @foreach (\App\Services\AssetMacros::ANSWERS as $answer)
                                    <option value="{{ $answer }}" @selected(($macro['ask'][$question] ?? 'optional') === $answer)>{{ trans('macros.ask_'.$answer) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                </div>
            </fieldset>
        </div>
    </details>
    <div class="macro-tools">
        <button type="button" class="btn btn-sm btn-default" data-do="up" title="{{ trans('documents.workshop.design.move_up') }}" aria-label="{{ trans('documents.workshop.design.move_up') }}">&uarr;</button>
        <button type="button" class="btn btn-sm btn-default" data-do="down" title="{{ trans('documents.workshop.design.move_down') }}" aria-label="{{ trans('documents.workshop.design.move_down') }}">&darr;</button>
        <button type="button" class="btn btn-sm btn-danger" data-do="remove" title="{{ trans('documents.workshop.design.remove') }}" aria-label="{{ trans('documents.workshop.design.remove') }}">&times;</button>
    </div>
</div>
