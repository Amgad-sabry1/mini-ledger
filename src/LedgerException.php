<?php
declare(strict_types=1);

namespace MiniLedger;

use RuntimeException;

/**
 * Raised for business-rule failures (insufficient funds, inactive account, ...).
 * The message is safe to show to the user.
 */
final class LedgerException extends RuntimeException
{
}
