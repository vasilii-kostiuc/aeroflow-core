<?php

declare(strict_types=1);

namespace App\UserAccess\Infrastructure\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Signs in the audio agent on the service-to-service endpoints under /internal
 * (task 038): its bearer token must equal AGENT_TOKEN, one static token per
 * installation. The agent is not an account, so it gets no user, only ROLE_AGENT.
 */
final readonly class AgentAccessTokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(
        #[Autowire(env: 'AGENT_TOKEN')]
        #[\SensitiveParameter]
        private string $agentToken,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        if ($this->agentToken === '' || !hash_equals($this->agentToken, $accessToken)) {
            throw new BadCredentialsException('Invalid agent token.');
        }

        return new UserBadge('agent', static fn (): InMemoryUser => new InMemoryUser('agent', null, ['ROLE_AGENT']));
    }
}
