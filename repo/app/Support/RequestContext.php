<?php

namespace App\Support;

class RequestContext
{
    protected static ?string $requestId = null;

    public static function setRequestId(string $id): void
    {
        self::$requestId = $id;
    }

    public static function requestId(): ?string
    {
        return self::$requestId;
    }
}
