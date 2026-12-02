<?php

declare(strict_types=1);

namespace Dandrum\PageBuilder\Contracts;

/**
 * Tells the renderer which hosts count as "own" when `pagebuilder.links.external_attributes` is set:
 * absolute links to these hosts (besides `app.url` and the current request host) get no external attributes.
 */
interface InternalHostResolver
{
    /**
     * @return list<string>
     */
    public function hosts(): array;
}
