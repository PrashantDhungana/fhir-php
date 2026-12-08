<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Auth;

interface AccessTokenProvider
{
    /**
     * Return a bearer token that is valid right now.
     *
     * @throws \PrashantDhungana\Fhir\Exception\AuthenticationException
     */
    public function getAccessToken(): string;

    /**
     * Forget any cached token, e.g. after the server rejected it with 401.
     */
    public function invalidate(): void;
}
