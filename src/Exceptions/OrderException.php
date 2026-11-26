<?php

namespace Platform\Webshop\Exceptions;

use RuntimeException;

/**
 * Eine Bestellung kann so nicht angenommen werden. Die Nachricht ist für den
 * Kunden gedacht (du-Form), der Code für das Frontend.
 */
class OrderException extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode, public readonly array $details = [])
    {
        parent::__construct($message);
    }
}
