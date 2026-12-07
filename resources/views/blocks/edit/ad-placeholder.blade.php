@props(['block', 'index', 'context' => []])

<div class="pb-block-body">
    <p class="pb-notice">{{ __('An ad may appear here. Whether and which one is decided by the ad management.') }}</p>
    @error('pageBuilderBlocks')
        <span class="pb-error">{{ $message }}</span>
    @enderror
</div>
