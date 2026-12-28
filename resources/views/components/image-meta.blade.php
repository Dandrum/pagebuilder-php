@props(['prefix', 'fields' => ['alt', 'caption', 'credit'], 'required' => [], 'readonly' => [], 'placeholders' => [], 'applyAll' => null, 'applyable' => ['alt', 'caption', 'credit'], 'hints' => [], 'paths' => [], 'note' => null])

{{-- Alt text, caption and photographer side by side (stacks in a narrow container). Read-only fields show a value instead of an input bound to the block.
    `paths` binds single fields to another property than `prefix` (editable library image texts).
    The wire:key holds the bound path: Livewire reads wire:model only once, so an input has to be rebuilt when its position changes.
    `applyAll` = ['block' => block id, 'item' => item id] (gallery items with siblings) adds an "Apply to all" button under the fields listed in `applyable`. --}}
@php
    $labels = [
        'alt' => __('Alt text'),
        'caption' => __('Caption'),
        'credit' => __('Photographer / source'),
    ];
@endphp

<div wire:key="pb-meta-{{ $prefix }}-{{ implode('-', $paths) }}-{{ implode('-', array_keys($readonly)) }}" class="pb-meta-row pb-meta-row--{{ count($fields) }}">
    @foreach($fields as $field)
        @php $path = $paths[$field] ?? $prefix.$field; @endphp
        <div class="pb-field pb-field--{{ $field }}">
            <label class="pb-label">
                {{ $labels[$field] }}@if(in_array($field, $required, true)) <span class="pb-required" aria-hidden="true">*</span>@endif
                @if(array_key_exists($field, $readonly))
                    <input type="text" value="{{ $readonly[$field] }}" class="pb-input pb-input--readonly" readonly />
                @else
                    <input
                        type="text"
                        wire:model.blur="{{ $path }}"
                        class="pb-input"
                        placeholder="{{ $placeholders[$field] ?? '' }}"
                        @if(in_array($field, $required, true)) required aria-required="true" @endif
                    />
                @endif
            </label>
            @if(! array_key_exists($field, $readonly) && ! in_array($field, $required, true) && isset($hints[$field]))
                <span class="pb-notice">{{ $hints[$field] }}</span>
            @endif
            @error($path)
                <span class="pb-error">{{ $message }}</span>
            @enderror
            @if($applyAll !== null && in_array($field, $applyable, true) && ! array_key_exists($field, $readonly))
                <button type="button" class="pb-link-button" wire:click="applyPageBuilderGalleryField('{{ $applyAll['block'] }}', '{{ $applyAll['item'] }}', '{{ $field }}')">{{ __('Apply to all') }}</button>
            @endif
        </div>
    @endforeach
</div>
@if($note !== null)
    <span class="pb-notice">{{ $note }}</span>
@endif
