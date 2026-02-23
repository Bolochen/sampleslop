<?php

namespace App\Exceptions;

use Exception;

class InsufficientStockException extends Exception
{
    public function __construct(string $productName, float $requested, float $available)
    {
        parent::__construct(
            "Insufficient stock for '{$productName}'. Requested: {$requested}, Available: {$available}"
        );
    }
}