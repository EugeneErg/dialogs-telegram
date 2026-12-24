<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram\Tests;

use EugeneErg\Dialogs\Chat;
use EugeneErg\DialogsTelegram\Address;
use EugeneErg\TelegramBotApiClient\Domain\Update\MessageReceived;
use EugeneErg\TelegramBotApiClient\Testing\FakeTelegram;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class AddressTest extends TestCase
{
    #[Test]
    #[DataProvider('provideItIsReadBackCases')]
    public function itIsReadBack(string $text, int $chat, int|null $topic): void
    {
        $address = Address::parse($text);

        $this->assertSame([$chat, $topic, $text], [$address->chat->value, $address->topic?->value, $address->toString()]);
    }

    /**
     * @return iterable<string, array{string, int, int|null}>
     */
    public static function provideItIsReadBackCases(): iterable
    {
        yield 'a person' => ['42', 42, null];

        yield 'a group' => ['-1001234567890', -1001234567890, null];

        yield 'a topic' => ['-1001234567890/17', -1001234567890, 17];
    }

    #[Test]
    #[DataProvider('provideNonsenseIsNoAddressCases')]
    public function nonsenseIsNoAddress(string $text): void
    {
        $this->expectException(InvalidArgumentException::class);
        Address::parse($text);
    }

    /**
     * @return iterable<int, array{string}>
     */
    public static function provideNonsenseIsNoAddressCases(): iterable
    {
        yield [''];

        yield ['@channel'];

        yield ['1/'];

        yield ["1\n"];

        yield ['1/2/3'];

        yield ['1.5'];
    }

    #[Test]
    public function aTopicIsAChatOfItsOwn(): void
    {
        $this->assertEquals(new Chat('bot', '-5/17'), $this->chat(['message_thread_id' => 17, 'is_topic_message' => true]));
        $this->assertEquals(new Chat('bot', '-5'), $this->chat(['message_thread_id' => 17]), 'a thread of replies');
    }

    /**
     * @param array<string, mixed> $message
     */
    private function chat(array $message): Chat
    {
        $update = (new FakeTelegram())->update(['message' => [
            'chat' => ['id' => -5, 'type' => 'supergroup', 'title' => 'Group'],
            'date' => 1,
            'text' => 'Hi',
        ] + $message]);
        $this->assertInstanceOf(MessageReceived::class, $update->event);

        return Address::of($update->event->message)->toChat('bot');
    }
}
