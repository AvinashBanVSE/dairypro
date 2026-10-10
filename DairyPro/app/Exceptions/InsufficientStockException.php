<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Raised when stock is insufficient to complete a delivery.
 *
 * Controllers catch this and map it to a 400 response (business-rule failure)
 * instead of a generic 500.
 */
class InsufficientStockException extends \Exception
{
}
