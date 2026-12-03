<?php

namespace App\Domain\Services\Exceptions;

use RuntimeException;

/**
 * FRD §1.9.1: a main service that has been used (a PO or a trip) can't be
 * deactivated — and neither can one with a sub-service tied to a trip, since
 * deactivating the main deactivates every sub-service.
 */
class MainServiceInUseException extends RuntimeException
{
    public static function inPurchaseOrder(): self
    {
        return new self(__('This main service is used in a purchase order or a trip, so it can\'t be deactivated.'));
    }

    public static function lockedSubService(): self
    {
        return new self(__('A sub-service under this main service is used in a trip, so the main service can\'t be deactivated.'));
    }
}
