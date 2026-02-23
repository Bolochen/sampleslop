<?php

namespace App\Exceptions;

use Exception;

class InvoiceNotCancellableException extends Exception
{
    public function __construct(string $reason)
    {
        parent::__construct("Invoice cannot be cancelled: {$reason}");
    }
}

class InvoiceNotConfirmableException extends Exception
{
    public function __construct(string $reason)
    {
        parent::__construct("Invoice cannot be confirmed: {$reason}");
    }
}

class InvoiceNotEditableException extends Exception
{
    public function __construct()
    {
        parent::__construct("Only draft invoices can be edited.");
    }
}