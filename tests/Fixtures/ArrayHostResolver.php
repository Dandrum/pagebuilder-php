<?php

declare(strict_types=1);

namespace Dandrum\PageBuilder\Tests\Fixtures;

use Dandrum\PageBuilder\Contracts\InternalHostResolver;

final class ArrayHostResolver implements InternalHostResolver
{
    /** @var list<string> */
    public static array $hosts = [];

    public function hosts(): array
    {
        return self::$hosts;
    }
}
