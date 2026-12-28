<?php

namespace App\Services;

use RuntimeException;

class SkillinLmsApiException extends RuntimeException
{
    public function __construct(private readonly int $httpStatus)
    {
        parent::__construct("LMS Skillin API returned HTTP {$httpStatus}.");
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }
}
