<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram;

use EugeneErg\TelegramBotApiClient\Domain\Chat\ChatUsername;

use function sprintf;

/**
 * A link that opens the bot with a code of Engine::invite(). UpdateReader gives the code back.
 */
final readonly class InvitationLink
{
    private ChatUsername $bot;

    /**
     * @param ChatUsername|string $bot its username
     */
    public function __construct(ChatUsername|string $bot)
    {
        $this->bot = $bot instanceof ChatUsername ? $bot : new ChatUsername($bot);
    }

    public function to(string $code): string
    {
        return sprintf('https://t.me/%s?start=%s', ltrim($this->bot->value, '@'), rawurlencode($code));
    }
}
