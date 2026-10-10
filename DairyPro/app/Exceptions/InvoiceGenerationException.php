<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Raised by InvoiceGeneratorService for business-rule failures during
 * monthly invoice generation (duplicate invoice, no billable items/amount).
 *
 * Controllers catch this and map it to a 400 response instead of a generic 500.
 */
class InvoiceGenerationException extends \Exception
{
}
