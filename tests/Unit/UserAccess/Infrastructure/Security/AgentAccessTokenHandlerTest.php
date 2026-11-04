<?php

declare(strict_types=1);

namespace App\Tests\Unit\UserAccess\Infrastructure\Security;

use App\UserAccess\Infrastructure\Security\AgentAccessTokenHandler;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;

final class AgentAccessTokenHandlerTest extends TestCase
{
    public function testTheAgentTokenSignsInTheAgent(): void
    {
        $badge = new AgentAccessTokenHandler('agent-secret')->getUserBadgeFrom('agent-secret');

        self::assertSame('agent', $badge->getUserIdentifier());
        self::assertSame(['ROLE_AGENT'], $badge->getUser()->getRoles());
    }

    public function testAnotherTokenIsRejected(): void
    {
        $this->expectException(BadCredentialsException::class);

        new AgentAccessTokenHandler('agent-secret')->getUserBadgeFrom('agent-secreT');
    }

    public function testNoTokenIsAcceptedWhenNoneIsConfigured(): void
    {
        $this->expectException(BadCredentialsException::class);

        new AgentAccessTokenHandler('')->getUserBadgeFrom('');
    }
}
