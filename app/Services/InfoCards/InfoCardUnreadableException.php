<?php

namespace App\Services\InfoCards;

use RuntimeException;

/**
 * Stored info card content that cannot be decrypted (wrong APP_KEY): preview, pdf and publication are refused instead
 * of showing an empty card.
 */
class InfoCardUnreadableException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(InfoCardService::MESSAGE_UNREADABLE);
    }
}
