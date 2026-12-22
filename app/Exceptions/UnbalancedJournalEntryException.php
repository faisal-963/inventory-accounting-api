<?php

namespace App\Exceptions;

use DomainException;

/**
 * Thrown when code tries to post a journal entry whose debits and credits differ.
 * This is a programming error, never a user error, so it is not rendered as 422.
 */
class UnbalancedJournalEntryException extends DomainException
{
}
