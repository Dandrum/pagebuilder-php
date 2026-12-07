# livewire-pagebuilder

Laravel Livewire block-based content builder. Stores a block list (`paragraph`, `heading`,
`image`, `image_text`, `quote`, `gallery`, `ad_placeholder`) as a single JSON document on any model column, so it can be plugged into
any Livewire component without forcing a base class.

Requires Laravel 11-13 and Livewire 3-4 (PHP 8.2+). Drag & drop needs Livewire 4 (`wire:sort`);
on Livewire 3 the grip handle does nothing and the move up/down buttons remain.

> **Integrating into a host app (for humans and Claude Code):** read
> [`docs/IMPLEMENTATION_GUIDE.md`](docs/IMPLEMENTATION_GUIDE.md) - checklist, database column, config, component
> code, media-library/picker contract, rendering, sanitizing, tests and troubleshooting.

## Install

As a VCS repository (not published on Packagist), same as `dandrum/datatable`:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/Dandrum/pagebuilder-php.git" }
    ],
    "require": {
        "dandrum/livewire-pagebuilder": "dev-main"
    }
}
```

Frontend requirements of the host app:

- **Trix** (`npm i trix`, `import 'trix'` in your JS bundle, `trix/dist/trix.css` in your CSS).
  Self-host it; do not load it from a CDN.
- **Alpine.js** - already bundled with Livewire 3/4, nothing to install.
- The package CSS (below).

## Usage

Add `HasPageBuilder` to any Livewire component, implement `getPageBuilderModel()`, and call
`initializePageBuilder()` from `mount()`:

```php
use Dandrum\PageBuilder\Concerns\HasPageBuilder;

class ArticleForm extends Component
{
    use HasPageBuilder;

    public Article $article;

    public function mount(Article $article): void
    {
        $this->article = $article;
        $this->initializePageBuilder();
    }

    protected function getPageBuilderModel(): Article
    {
        return $this->article;
    }

    public function save(): void
    {
        $this->validate($this->pageBuilderRules(), $this->pageBuilderMessages());

        $this->article->content = $this->getPageBuilderDocumentArray(); // normalized + sanitized
        $this->article->save();
    }
}
```

```blade
<x-pagebuilder::editor
    :blocks="$pageBuilderBlocks"
    :block-types="$this->pageBuilderBlockTypes()"
    :context="$this->pageBuilderEditorContext()"
/>
```

Render the stored JSON anywhere (works outside Livewire):

```blade
<div class="pb-content">
    <x-pagebuilder::render :blocks="$article->content" />
</div>
```

`getPageBuilderStorageField()` defaults to `'content'`. The stored value may be a JSON string or an
array (a model cast).

## Styling

The package ships two plain CSS files (no Tailwind, no build step of its own). Import them from the
host's stylesheet:

```css
@import 'trix/dist/trix.css';
@import '../../vendor/dandrum/livewire-pagebuilder/resources/css/pagebuilder-editor.css'; /* editor UI */
@import '../../vendor/dandrum/livewire-pagebuilder/resources/css/pagebuilder-content.css'; /* rendered output */
```

Everything is driven by custom properties with neutral defaults. Override them after the import by
redeclaring them on `.pagebuilder` (editor) or `.pb-content` (output):

| Selector | Variables |
|---|---|
| `.pagebuilder` | `--pb-color-text`, `--pb-color-muted`, `--pb-color-border`, `--pb-color-surface`, `--pb-color-surface-muted`, `--pb-color-accent`, `--pb-color-on-accent`, `--pb-color-danger`, `--pb-focus-ring`, `--pb-radius`, `--pb-space-1` ... `--pb-space-6`, `--pb-font` |
| `.pb-content` | `--pb-content-font`, `--pb-content-color`, `--pb-content-measure`, `--pb-content-gap`, `--pb-link`, `--pb-caption-color`, `--pb-content-radius`, `--pb-heading-font`, `--pb-heading-weight` (700), `--pb-h1-size` (2em), `--pb-h2-size` (1.6em), `--pb-h3-size` (1.3em), `--pb-h4-size` (1.15em), `--pb-h5-size` / `--pb-h6-size` (1em) |

`php artisan vendor:publish --tag=pagebuilder-assets` copies the CSS files to
`resources/css/vendor/pagebuilder` if you prefer a copy over importing from `vendor/`.

## Config (`config/pagebuilder.php`)

| Key | Default | Meaning |
|---|---|---|
| `blocks` | all six | Registered block type classes |
| `max_blocks` | `200` | Validation cap for the number of blocks |
| `max_html_length` | `20000` | Validation cap for one paragraph's HTML |
| `max_quote_length` | `500` | Validation cap and storage truncation for a quote block's plain text |
| `alignment` | `true` | `false`: no alignment buttons (left/center/right, paragraph and image + text), the renderer ignores `align` |
| `sanitizer.allowed` | `p,div,br,strong,em,a[href],ul,ol,li,h2,h3,h4,h5,h6,blockquote` | HTMLPurifier whitelist (headings and quotes come from the Trix toolbar). No `h1` (reserved for the page title): a stored or pasted `<h1>` becomes `<h2>` when sanitizing and again when rendering |
| `sanitizer.schemes` / `nofollow` / `cache_path` | `http,https,mailto` / `true` / `null` | URI schemes, `rel=nofollow`, definition cache (`false` = none) |
| `image.source` | `url` | `url` stores `data.url` (`data.imageUrl` for image + text); `media` stores `data.media_id`. All `image.*` options apply to both image-bearing blocks |
| `image.resolver` | `null` | `ImageMediaResolver` class, required for `media` |
| `image.upload` | `immediate` | `immediate`, `deferred` (stored on save) or `off` |
| `image.picker` | `false` | Show "Choose from library" |
| `image.upload_required` | `['alt']` | Subset of `alt`, `caption`, `credit` required with a new upload. Fields not listed are optional (the max length still applies); an optional alt text shows a hint in the editor |
| `links.external_attributes` | `[]` (off) | Attributes added at render time (never stored) to absolute http(s) links whose host is not own, e.g. `['rel' => 'noopener noreferrer', 'target' => '_blank']`. Existing `rel`/`target` are replaced; relative, `#` and `mailto:` links and links to own hosts get none |
| `links.internal_hosts` | `null` | Class implementing `Dandrum\PageBuilder\Contracts\InternalHostResolver` (`hosts(): list<string>`) with further own hosts. Own hosts always include the host of `app.url` and of the current request; `www.`, ports and case are ignored |
| `image.render_view` | `null` | View used by `<x-pagebuilder::render>` for image blocks and the image side of image + text blocks (receives `data`, `block`, `media`) |
| `image.notice` | `null` | Text shown when neither picker nor upload is available |
| `image.max_upload_kb` | `10240` | Largest accepted image file in KB (server rule, gallery client pre-check, messages) |
| `gallery.max_images` | `30` | Maximum images per gallery (validation, normalization, the editor's add button) |
| `gallery.render_view` | `null` | View used instead of the plain list; receives `images` (resolved: `id`, `media`, `url`, `alt`, `caption`, `credit`), `slideshow`, `block`, `data` |

Override `pageBuilderImageOptions()` on the component to change these per component.

## Media library integration (`image.source = media`)

1. Implement `Contracts\ImageMediaResolver` (`findMany`, `previewUrl`, `metadata`) and set
   `image.resolver`. Optionally also implement `Contracts\ImagePreviewSrcset` (`previewSrcset()`, a
   `w` srcset or null) so the editor preview is sharp on high-density screens.
2. With `image.picker = true` the block's button dispatches the browser/Livewire event
   `pagebuilder-pick-image` with `{ blockId }`. The host shows its own picker and answers with
   `$this->dispatch('pagebuilder-image-picked', blockId: $id, mediaId: $mediaId)`. The trait ignores
   ids it does not own (several editors per page) and validates `mediaId` against
   `pageBuilderMediaIdRules()` - override that protected method to add rules such as "belongs to
   this site". A client can dispatch the event itself, so the same rules run again on save.
3. Uploads: with `upload = deferred` the file stays in `$pageBuilderUploads[$blockId]` until the
   host calls `storePendingPageBuilderUploads()` (after validation and authorization). That calls
   `storePageBuilderUpload($blockId, $file, $data)`, which returns the keys to merge into the block
   (`['media_id' => 12]`). `pageBuilderUploadRules()` sets the file rules. With `immediate` the same
   hook runs right after the upload is validated. `uploadPageBuilderImage()` is no longer abstract:
   the default `storePageBuilderUpload()` delegates to it for `url`-source hosts.
4. `pageBuilderRules()` / `pageBuilderMessages()` return rules without validating, so a host merges
   them into its own `validate()` call.

## Rich text (Trix) toolbar

Paragraph and image + text blocks share one Trix toolbar: bold, italic, headings H2-H6 (no H1), link, bullet and
numbered list, quote. Trix only knows `heading1` natively, so `components/rich-text.blade.php` registers
`heading2`..`heading6` on `Trix.config.blockAttributes` from an Alpine `x-init` before the HTML is loaded
(no JS file, no build step in the package - the host only loads Trix). Headings and quotes are stored as
`<h2>`-`<h6>` and `<blockquote>`; keep them in `sanitizer.allowed` if you override that list, and the
rendered `.pb-prose` styles them (`--pb-heading-font`, `--pb-heading-weight`, `--pb-h1-size` ... `--pb-h6-size`, `--pb-quote-border`, `--pb-quote-color`).

The editor shows a non-blocking warning (`.pb-notice--warning`, live via Alpine on `$wire.pageBuilderBlocks`) when the headings skip a level (e.g. H2 then H4). Hosts can run the same check with `PageBuilderDocument::skipsHeadingLevel()`.

**Resize and alignment.** The Trix area is `resize: vertical; overflow: auto` with
`--pb-editor-min-height` (default `9rem`), so users drag it taller. Paragraph and image + text blocks
get three icon buttons (`components/align-tools.blade.php`, only when `context.alignment` / the
`alignment` option is on) that write `data.align` (`left|center|right`; `justify` stays valid but has no
button) by block id via `$wire.$set('pageBuilderBlocks.<i>.data.align', v, false)`; the Trix area binds
`text-align` to the same value (`rich-text` prop `alignable`). The renderer adds `pb-align-*` (paragraph
block, and the text part of image + text); unknown values normalize to `left`.
The standalone `heading` block is still shipped but not needed any more - leave it out of `blocks`.

## Image + text block

`image_text` is an image-bearing block (`Contracts\ImageBearingBlock`, like `image`) plus a rich text and
`imagePosition` (`left`|`right`, switchable in the editor). It uses the same `image.*` options, picker and
upload events (`pagebuilder-pick-image` / `pagebuilder-image-picked` carry the block id for both types), the
same deferred upload and `upload_required` metadata, and its `media_id` is part of
`PageBuilderDocument::mediaIds()`. Its text counts in `plainText()`. The render view puts the image beside
the text (stacked below 40rem); `image.render_view` renders the image side.

## Sanitizing

Paragraph / image+text HTML is sanitized with HTMLPurifier (`ezyang/htmlpurifier`, a hard
dependency) whenever a document is normalized: `PageBuilderDocument::normalized()`, which
`getPageBuilderDocumentArray()` / `getPageBuilderDocumentJson()` apply. Normalization also drops
unknown, malformed and duplicate-id blocks, empty paragraphs, and unknown data keys; it is
idempotent. Rebind `Contracts\HtmlSanitizer` to use a different sanitizer. The render views output
the stored HTML as-is, so always store normalized documents.

## JSON schema

```json
{
    "version": 1,
    "blocks": [
        { "id": "uuid", "type": "heading", "data": { "level": 2, "text": "...", "align": "left" } },
        { "id": "uuid", "type": "paragraph", "data": { "html": "<p>...</p>", "align": "left" } },
        { "id": "uuid", "type": "image", "data": { "media_id": 12, "caption": "optional override" } },
        { "id": "uuid", "type": "image", "data": { "url": "...", "alt": "...", "caption": "..." } },
        { "id": "uuid", "type": "image_text", "data": { "imageUrl": "...", "alt": "...", "imagePosition": "left|right", "html": "...", "align": "left" } },
        { "id": "uuid", "type": "image_text", "data": { "media_id": 12, "caption": "optional override", "imagePosition": "right", "html": "..." } }
    ]
}
```

## Extending with new block types

Implement `Dandrum\PageBuilder\Contracts\BlockType` (and optionally `ContentAwareBlock` to
normalize/sanitize your data and contribute to the plain text), then publish the config
(`php artisan vendor:publish --tag=pagebuilder-config`) and append the class to `blocks`.

## Upgrade notes

- Package views no longer use Tailwind utility classes: import the shipped CSS (above).
- `uploadPageBuilderImage()` is no longer abstract (it throws unless overridden).
- Image blocks have new data keys `media_id` and `credit`; existing documents keep working.
- Paragraph `trix-change` now stores `trix.value` and syncs by block id instead of `@entangle`.
- `ezyang/htmlpurifier` is now required.

## Tests

```sh
composer install
vendor/bin/phpunit
```

See `.claude/rules/` for architecture, Laravel conventions, and testing notes.

## Ad space block

`ad_placeholder` ("Werbefläche") marks where the host app may show an ad. `data` is `{"slot":"article"}` (an unknown
slot becomes `article`); the block has no inputs, never outputs text (its render view is empty) and has no plain text.
At most one per document: `PageBuilderDocument::normalized()` keeps the first and drops the rest, the editor refuses
to insert or duplicate a second one, and `pageBuilderRules()` fails on `pageBuilderBlocks` with "There can be only
one ad space per text.". It may be the first, last or only block. The host reads the position from the stored document.
Apps that do not want it leave `AdPlaceholderBlock` out of `pagebuilder.blocks` or filter `pageBuilderBlockTypes()`.

## Quote block

`quote` is a pull quote: `data` holds only `text` (plain text, no HTML, no alignment/size/author).
Normalizing strips tags (also entity-encoded ones), collapses whitespace and newlines, truncates to
`max_quote_length` and drops an empty quote. The editor is a plain `<textarea>` (`wire:model.blur`, same
as the heading input); the renderer outputs `<figure class="pb-block pb-block--quote"><blockquote
class="pb-quote"><p>text</p></blockquote></figure>`, escaped. Style it with `--pb-quote-block-font`,
`--pb-quote-block-color`, `--pb-quote-block-accent`, `--pb-quote-block-size`, `--pb-quote-block-margin`
(on `.pb-content`; the editor hint reads `--pb-quote-block-accent`/`-font` too). It is deliberately distinct from
the subtle inline `blockquote` inside `.pb-prose` (`--pb-quote-border`/`--pb-quote-color`). A too-long
text uses the message "A quote may be at most :max characters long.".

## Gallery block

`gallery` holds `data.slideshow` (bool, default false) and an ordered `data.items[]`; every item has its own `id`
(uuid), `media_id` (or `url` with `image.source` `url`) and an optional `caption` (per-usage override). Images use the
same options (`image.*`: source, upload mode, picker, `upload_required`) and the same editor field as an image block, so a
host's picker and upload hooks work unchanged: the id passed as `blockId` (to `pagebuilder-pick-image`,
`storePageBuilderUpload()`, `pageBuilderUploads.{id}`) is the **item** id. Editor actions: `addPageBuilderGalleryItem($blockId)`
(no-op at `gallery.max_images`), `removePageBuilderGalleryItem($blockId, $itemId)`, `movePageBuilderGalleryItem($blockId, $itemId, $offset)`.
Normalizing drops empty items, keeps/renews item ids, truncates to the maximum and drops a gallery without images.
`PageBuilderDocument::mediaIds()` includes the items' `media_id`. The renderer resolves the items (missing media are skipped) and
either includes `gallery.render_view` or prints a JS-free `<div class="pb-block pb-block--gallery"><ul class="pb-gallery">` of figures
(`--pb-gallery-gap`). The slideshow/lightbox behaviour is the host's job (hook view).

**Upload in batches.** The "Upload several images" input does not use `wire:model`: it sends the files client-side in
sequential batches of 5 through `$wire.$uploadMultiple()` (one request with every file would hit body-size and
`max_file_uploads` limits, and a failed Livewire upload would block the upload queue of the block). The Alpine logic is inline in
`blocks/edit/gallery.blade.php`, so the host needs no JS registration or build change (Alpine itself, as shipped by Livewire, is
required). Per file it shows a status ("waiting / uploading / transferred / Error"), plus an overall progress line. Files that are not
JPG/PNG/WebP, larger than `image.max_upload_kb` or beyond the free slots are rejected before sending, each with a message. A per-batch
watchdog (180 s) cancels a hanging batch with `$wire.$cancelUpload()`; a failed batch never stops the later ones. The input is disabled
while busy; saving during an upload keeps only the batches already transferred. The server hook `updatedPageBuilderGalleryUploads()`
is unchanged (limit, per-file validation). A failed transfer shows the package message "The transfer failed. …" (de + en) instead of
Livewire's English text. Pending previews use `loading="lazy" decoding="async"`.

**Host messages for per-file validation.** `updatedPageBuilderUploads()` validates with `pageBuilderMessages()` merged with the
host's optional `pageBuilderUploadMessages(): array` (not declared by the trait, so a host trait can define it without `insteadof`),
e.g. `return $this->mediaFileMessages('pageBuilderUploads.*');`. The file rules follow `image.max_upload_kb` (default 10240) and
`pageBuilderUploadRules()`.
