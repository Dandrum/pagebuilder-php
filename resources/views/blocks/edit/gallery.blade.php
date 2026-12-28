@props(['block', 'index', 'context' => []])

{{-- Gallery: the slideshow switch plus one image slot per item (same image field as an image block, keyed by the item id). --}}
@php
    $blockId = $block['id'];
    $items = array_values(array_filter((array) ($block['data']['items'] ?? []), 'is_array'));
    $count = count($items);
    $max = (int) ($context['galleryMax'] ?? \Dandrum\PageBuilder\Blocks\GalleryBlock::maxImages());
    $base = 'pageBuilderBlocks.'.$index.'.data.';
@endphp

<div class="pb-block-body pb-gallery-edit">
    <label wire:key="pb-gallery-slideshow-{{ $index }}" class="pb-switch">
        <input type="checkbox" wire:model.live="{{ $base }}slideshow" class="pb-switch-input" />
        <span class="pb-switch-label">{{ __('Show as slideshow') }}</span>
    </label>
    @error($base.'slideshow')
        <span class="pb-error">{{ $message }}</span>
    @enderror

    @if($count === 0)
        <p class="pb-notice">{{ __('This gallery has no images yet.') }}</p>
    @endif

    <div class="pb-gallery-items">
    @foreach($items as $j => $item)
        @php $itemId = (string) ($item['id'] ?? ''); @endphp

        <div wire:key="pb-gallery-item-{{ $itemId }}" class="pb-gallery-item">
            <div class="pb-gallery-item-header">
                <span class="pb-gallery-item-title">{{ __('Image :n of :total', ['n' => $j + 1, 'total' => $count]) }}</span>
                <div class="pb-gallery-item-actions">
                    <button type="button" class="pb-icon-button" wire:click="movePageBuilderGalleryItem('{{ $blockId }}', '{{ $itemId }}', -1)" @disabled($j === 0) aria-label="{{ __('Move image :n up', ['n' => $j + 1]) }}" title="{{ __('Move up') }}">
                        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 3a.75.75 0 0 1 .53.22l5.5 5.5a.75.75 0 1 1-1.06 1.06L10 4.81 5.03 9.78a.75.75 0 0 1-1.06-1.06l5.5-5.5A.75.75 0 0 1 10 3Z" clip-rule="evenodd"/></svg>
                    </button>
                    <button type="button" class="pb-icon-button" wire:click="movePageBuilderGalleryItem('{{ $blockId }}', '{{ $itemId }}', 1)" @disabled($j === $count - 1) aria-label="{{ __('Move image :n down', ['n' => $j + 1]) }}" title="{{ __('Move down') }}">
                        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 17a.75.75 0 0 1-.53-.22l-5.5-5.5a.75.75 0 1 1 1.06-1.06L10 15.19l4.97-4.97a.75.75 0 1 1 1.06 1.06l-5.5 5.5A.75.75 0 0 1 10 17Z" clip-rule="evenodd"/></svg>
                    </button>
                    <button type="button" class="pb-icon-button pb-icon-button--danger" wire:click="removePageBuilderGalleryItem('{{ $blockId }}', '{{ $itemId }}')" wire:confirm="{{ __('Remove this image from the gallery?') }}" aria-label="{{ __('Remove image :n from the gallery', ['n' => $j + 1]) }}" title="{{ __('Delete') }}">
                        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5.06l.3-7.5Z" clip-rule="evenodd"/></svg>
                    </button>
                </div>
            </div>

            @include('pagebuilder::components.image-field', [
                'block' => ['id' => $itemId, 'data' => $item],
                'index' => $index,
                'context' => $context,
                'urlKey' => 'url',
                'prefix' => $base.'items.'.$j.'.',
                'clearable' => false,
                'applyAll' => $count > 1 ? ['block' => $blockId, 'item' => $itemId] : null,
            ])
        </div>
    @endforeach
    </div>

    @error($base.'items')
        <span class="pb-error">{{ $message }}</span>
    @enderror
    @php
        $uploadName = 'pageBuilderGalleryUploads.'.$blockId;
        $uploadOn = ($context['options']['upload'] ?? 'immediate') !== 'off';
        $englishDefault = 'The '.$uploadName.' failed to upload.';
        $transferFailed = __('The transfer failed. The files may be too large or the connection was interrupted. Please try again.');
        $uploadMessages = collect((array) $errors->get($uploadName))
            ->map(fn ($message) => $message === $englishDefault ? $transferFailed : $message)
            ->when($errors->has($uploadName.'.*'), fn ($c) => $c->push($transferFailed))
            ->unique()
            ->values();
        $maxMb = max(1, (int) floor(((int) config('pagebuilder.image.max_upload_kb', 10240)) / 1024));
        $uploadConfig = [
            'name' => $uploadName,
            'batch' => 5,
            'timeout' => 180000,
            'maxBytes' => $maxMb * 1024 * 1024,
            't' => [
                'type' => __('Only JPG, PNG and WebP images are allowed.'),
                'size' => __('The image may be at most :max MB.', ['max' => $maxMb]),
                'full' => __('The gallery is full (at most :max images).', ['max' => $max]),
                'failed' => $transferFailed,
                'timeout' => __('The upload took too long and was cancelled.'),
                'wait' => __('waiting'),
                'up' => __('uploading'),
                'done' => __('transferred'),
                'error' => __('Error'),
                'progress' => __('Images :from–:to of :total are being uploaded … :progress %'),
            ],
        ];
    @endphp

    @foreach($uploadMessages as $message)
        <span class="pb-error">{{ $message }}</span>
    @endforeach

    {{-- Files are sent in sequential batches (see x-data): one request with every file hits body/file-count limits and a failed Livewire upload would block the queue. --}}
    <div
        data-pb-gallery-upload="{{ $uploadName }}"
        data-free="{{ max(0, $max - $count) }}"
        class="pb-gallery-upload"
        x-data="{
            cfg: @js($uploadConfig),
            rows: [],
            busy: false,
            progress: 0,
            from: 0,
            to: 0,
            total: 0,
            get label() {
                return this.cfg.t.progress
                    .replace(':from', this.from).replace(':to', this.to)
                    .replace(':total', this.total).replace(':progress', Math.round(this.progress));
            },
            stateText(row) {
                return row.state === 'error' && row.msg ? this.cfg.t.error + ': ' + row.msg : this.cfg.t[row.state];
            },
            async pick(event) {
                const input = event.target;
                const files = Array.from(input.files || []);
                input.value = '';
                if (this.busy || !files.length) return;
                const types = ['image/jpeg', 'image/png', 'image/webp'];
                const free = parseInt(this.$root.dataset.free, 10) || 0;
                const rows = [];
                const queue = [];
                files.forEach((file) => {
                    const row = { name: file.name, state: 'wait', msg: '' };
                    const typeOk = types.includes(file.type) || /\.(jpe?g|png|webp)$/i.test(file.name);
                    if (!typeOk) { row.state = 'error'; row.msg = this.cfg.t.type; }
                    else if (file.size > this.cfg.maxBytes) { row.state = 'error'; row.msg = this.cfg.t.size; }
                    else if (queue.length >= free) { row.state = 'error'; row.msg = this.cfg.t.full; }
                    else { queue.push({ file, row }); }
                    rows.push(row);
                });
                this.rows = rows;
                if (!queue.length) return;
                const batches = [];
                for (let i = 0; i < queue.length; i += this.cfg.batch) batches.push(queue.slice(i, i + this.cfg.batch));
                this.busy = true;
                this.total = queue.length;
                this.progress = 0;
                for (let b = 0; b < batches.length; b++) {
                    this.from = b * this.cfg.batch + 1;
                    this.to = b * this.cfg.batch + batches[b].length;
                    batches[b].forEach((entry) => { entry.row.state = 'up'; });
                    await this.send(batches[b], b, batches.length);
                }
                this.busy = false;
            },
            send(batch, index, count) {
                return new Promise((resolve) => {
                    let settled = false;
                    let timer = null;
                    const end = (ok, msg) => {
                        if (settled) return;
                        settled = true;
                        clearTimeout(timer);
                        batch.forEach((entry) => {
                            entry.row.state = ok ? 'done' : 'error';
                            entry.row.msg = ok ? '' : (msg || this.cfg.t.failed);
                        });
                        this.progress = ((index + 1) / count) * 100;
                        resolve(ok);
                    };
                    timer = setTimeout(() => {
                        try { this.$wire.$cancelUpload(this.cfg.name); } catch (e) {}
                        end(false, this.cfg.t.timeout);
                    }, this.cfg.timeout);
                    try {
                        this.$wire.$uploadMultiple(
                            this.cfg.name,
                            batch.map((entry) => entry.file),
                            () => end(true),
                            () => end(false),
                            (e) => { this.progress = ((index + (e.detail.progress / 100)) / count) * 100; },
                            () => end(false)
                        );
                    } catch (e) {
                        end(false);
                    }
                });
            }
        }"
    >
        <div class="pb-row pb-gallery-footer">
            <button type="button" class="pb-button" wire:click="addPageBuilderGalleryItem('{{ $blockId }}')" @disabled($count >= $max)>{{ __('Add image') }}</button>
            @if($uploadOn)
                <label class="pb-button pb-file-button" @if($count >= $max) aria-disabled="true" @endif>
                    {{ __('Upload several images') }}
                    <input type="file" accept="image/jpeg,image/png,image/webp" multiple x-on:change="pick($event)" x-bind:disabled="busy" class="pb-file" />
                </label>
            @endif
            <span class="pb-gallery-count">{{ __(':count of :max images', ['count' => $count, 'max' => $max]) }}</span>
        </div>

        @if($uploadOn)
            <div x-show="busy" x-cloak class="pb-gallery-upload-status" role="status" aria-live="polite">
                <progress class="pb-gallery-upload-progress" max="100" x-bind:value="progress"></progress>
                <span class="pb-notice" x-text="label"></span>
                <span class="pb-notice">{{ __('Please wait until all images are uploaded before saving.') }}</span>
            </div>
            <ul wire:ignore x-show="rows.length" x-cloak class="pb-gallery-upload-list">
                <template x-for="(row, i) in rows" x-bind:key="i">
                    <li class="pb-gallery-upload-row" x-bind:data-state="row.state">
                        <span class="pb-gallery-upload-name" x-text="row.name"></span>
                        <span class="pb-gallery-upload-state" x-bind:class="row.state === 'error' ? 'pb-error' : 'pb-notice'" x-text="stateText(row)"></span>
                    </li>
                </template>
            </ul>
        @endif
    </div>
</div>
