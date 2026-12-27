{{-- The original paper form. Included by workshop-label, which provides $label and $values. --}}
<style nonce="{{ csrf_token() }}">
    .legacy-label { width: 170mm; max-width: 100%; margin: 10mm auto; background: #fff; border-collapse: collapse; table-layout: fixed; break-inside: avoid; }
    .legacy-label td { border: 1px solid #000; padding: 1mm 2mm; vertical-align: top; overflow-wrap: anywhere; }
    .legacy-label .title { height: 20mm; text-align: center; vertical-align: middle; font-size: 15pt; font-weight: bold; }
    .legacy-label .logo { text-align: center; vertical-align: middle; }
    .legacy-label .logo img { max-width: 100%; max-height: 16mm; }
    .legacy-label .tall { height: 22mm; }
    .legacy-label .notes { height: 16mm; }
    .legacy-label .text { white-space: pre-line; }
</style>
{{-- Two copies on a sheet, like the paper form. --}}
@foreach ([1, 2] as $copy)
    <table class="legacy-label">
        <colgroup><col style="width: 50%"><col style="width: 32%"><col style="width: 18%"></colgroup>
        <tr>
            <td class="title" colspan="2"><span data-field="title">{{ $label('title') }}</span></td>
            <td class="logo">
                @if ($snipeSettings->acceptance_pdf_logo ?: $snipeSettings->logo)
                    <img src="{{ Storage::disk('public')->url($snipeSettings->acceptance_pdf_logo ?: $snipeSettings->logo) }}" alt="{{ $snipeSettings->site_name }}">
                @else
                    <bdi>{{ $snipeSettings->site_name }}</bdi>
                @endif
            </td>
        </tr>
        <tr>
            <td>{{ $label('model') }}: <bdi data-field="model">{{ $values['model'] }}</bdi></td>
            <td colspan="2">{{ $label('sent_at') }}: <bdi data-field="sent_at">{{ $values['sent_at'] }}</bdi></td>
        </tr>
        <tr>
            <td class="tall">{{ $label('fault') }}: <bdi data-field="fault">{{ $values['fault'] }}</bdi>
                <div class="text"><bdi data-field="fault_notes">{{ $values['fault_notes'] }}</bdi></div>
            </td>
            <td class="tall" colspan="2">{{ $label('sent_to') }}: <bdi data-field="sent_to">{{ $values['sent_to'] }}</bdi></td>
        </tr>
        <tr>
            <td>{{ $label('contact_phone') }}: <bdi data-field="contact_phone">{{ $values['contact_phone'] }}</bdi></td>
            <td colspan="2">{{ $label('sender') }}: <bdi data-field="sender">{{ $values['sender'] }}</bdi></td>
        </tr>
        <tr>
            <td>{{ $label('asset_tag') }}: <bdi data-field="asset_tag">{{ $values['asset_tag'] }}</bdi></td>
            <td colspan="2">{{ $label('belongs_to') }}: <bdi data-field="belongs_to">{{ $values['belongs_to'] }}</bdi></td>
        </tr>
        <tr>
            <td class="notes" colspan="3">{{ $label('workshop_notes') }}: <bdi data-field="workshop_notes"></bdi></td>
        </tr>
    </table>
@endforeach
