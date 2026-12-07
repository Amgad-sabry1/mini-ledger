<?php
declare(strict_types=1);

namespace MiniLedger;

use RuntimeException;

/**
 * Business-rule error; the message is safe to show to the user.
 */
final class LedgerException extends RuntimeException
{
}
