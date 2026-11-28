<?php

namespace App\Support;

use RuntimeException;

/** Equivalent of Flask's ApiError: rendered as {"error": message} with the given HTTP status. */
class ApiError extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 400)
    {
        parent::__construct($message);
    }
}
