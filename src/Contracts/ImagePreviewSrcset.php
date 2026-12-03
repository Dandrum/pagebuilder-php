<?php

declare(strict_types=1);

namespace Dandrum\PageBuilder\Contracts;

/**
 * Optional companion of {@see ImageMediaResolver}: lets the host give the editor preview a responsive
 * `srcset` so it stays sharp on high-density screens. A resolver that does not implement it simply
 * renders the preview from `previewUrl()` alone.
 */
interface ImagePreviewSrcset
{
    /**
     * A `w` descriptor srcset for the editor preview (e.g. "/a-640.jpg 640w, /a-960.jpg 960w"),
     * or null when there is nothing better than `previewUrl()`.
     */
    public function previewSrcset(mixed $media): ?string;
}
