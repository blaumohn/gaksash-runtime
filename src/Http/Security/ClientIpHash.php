<?php

namespace Gaksash\Runtime\Security;

use Gaksash\Runtime\IpResolver;
use Psr\Http\Message\ServerRequestInterface;

/**
 * IP-Hash des Absenders einer Anfrage: Adresse über IpResolver (mit oder
 * ohne Proxy-Header), gehasht mit dem Salz der Site. Schlüssel von
 * Ratenbegrenzung und CAPTCHA tragen diesen Hash statt der Adresse.
 *
 * @internal
 */
final class ClientIpHash
{
    public function __construct(
        private readonly IpResolver $ipResolver,
        private readonly IpHashService $ipHash,
        private readonly bool $trustProxy
    ) {
    }

    public function of(ServerRequestInterface $request): string
    {
        $ip = $this->ipResolver->resolve($request, $this->trustProxy);
        return $this->ipHash->hashIp($ip);
    }
}
