<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Unrecoverable provider error (invalid number, non-existent address, etc.).
 * Message must be dropped immediately without retries.
 */
class ProviderHardFailureException extends RuntimeException {}
