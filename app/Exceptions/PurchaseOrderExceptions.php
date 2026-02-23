<?php

namespace App\Exceptions;

use Exception;

class PurchaseOrderNotCancellableException extends Exception
{
    public function __construct(string $reason)
    {
        parent::__construct("Purchase order cannot be cancelled: {$reason}");
    }
}

class PurchaseOrderNotReceivableException extends Exception
{
    public function __construct(string $reason)
    {
        parent::__construct("Purchase order cannot be received: {$reason}");
    }
}