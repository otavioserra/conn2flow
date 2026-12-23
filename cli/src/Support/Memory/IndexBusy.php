<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Support\Memory;

use RuntimeException;

/** Another program is using the document: it changed after it was read, or access was denied. */
final class IndexBusy extends RuntimeException
{
    public function __construct(string $message, public readonly bool $denied = false)
    {
        parent::__construct($message);
    }
}
