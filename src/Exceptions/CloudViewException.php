<?php

declare(strict_types=1);

namespace Jasontorres\CloudView\Exceptions;

use RuntimeException;

class CloudViewException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 422,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
