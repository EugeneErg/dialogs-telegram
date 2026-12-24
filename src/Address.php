<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram;

use EugeneErg\Dialogs\Chat;
use EugeneErg\TelegramBotApiClient\Domain\Chat\ChatId;
use EugeneErg\TelegramBotApiClient\Domain\Message\Message;
use EugeneErg\TelegramBotApiClient\Domain\Message\MessageThreadId;
use InvalidArgumentException;

use function sprintf;

/**
 * A chat of Telegram as an address of dialogs: "42", or "-1001234/17" for a topic of a forum. Each topic is a chat of its
 * own: a dialog begun in one does not go on in another.
 */
final readonly class Address
{
    public function __construct(
        public ChatId $chat,
        public MessageThreadId|null $topic = null,
    ) {
    }

    public static function parse(string $address): self
    {
        if (preg_match('~^(-?\\d{1,18})(?:/(\\d{1,18}))?$~D', $address, $match) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is no address of a chat in Telegram.', $address));
        }

        return new self(
            new ChatId((int) $match[1]),
            isset($match[2]) ? new MessageThreadId((int) $match[2]) : null,
        );
    }

    /**
     * A thread of replies in a usual group is no topic.
     */
    public static function of(Message $message): self
    {
        return new self($message->chat->id, $message->topicMessage ? $message->threadId : null);
    }

    public function toString(): string
    {
        return $this->chat->value . ($this->topic === null ? '' : '/' . $this->topic->value);
    }

    /**
     * @param string $channel the name of the bot among the channels of dialogs
     */
    public function toChat(string $channel): Chat
    {
        return new Chat($channel, $this->toString());
    }
}
