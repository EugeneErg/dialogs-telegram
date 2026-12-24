<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram\Tests;

use EugeneErg\Dialogs\Exceptions\ForgedRequestException;
use EugeneErg\DialogsTelegram\TelegramReceiver;
use EugeneErg\DialogsTelegram\Tests\Support\MovingClock;
use EugeneErg\DialogsTelegram\UpdateReader;
use EugeneErg\TelegramBotApiClient\Domain\Update\Webhook\WebhookSecret;
use EugeneErg\TelegramBotApiClient\Testing\FakeTelegram;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use const JSON_THROW_ON_ERROR;

/**
 * @internal
 */
final class TelegramReceiverTest extends TestCase
{
    #[Test]
    public function aMessageComes(): void
    {
        $messages = $this->receiver()->read($this->request('secret', ['message' => [
            'message_id' => 1, 'date' => 1, 'text' => 'Hi', 'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Ann'],
            'chat' => ['id' => 42, 'type' => 'private', 'first_name' => 'Ann'],
        ]]));

        $this->assertCount(1, $messages);
        $this->assertSame('Hi', $messages[0]->text());
    }

    #[Test]
    public function whatIsNotForDialogs(): void
    {
        $this->assertSame([], $this->receiver()->read($this->request('secret', ['something_new' => ['id' => 1]])));
    }

    #[Test]
    #[DataProvider('provideAForgedRequestCases')]
    public function aForgedRequest(string|null $secret): void
    {
        $this->expectException(ForgedRequestException::class);
        $this->receiver()->read($this->request($secret, []));
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function provideAForgedRequestCases(): iterable
    {
        yield 'a wrong secret' => ['wrong'];

        yield 'no secret' => [null];
    }

    private function receiver(): TelegramReceiver
    {
        return new TelegramReceiver(
            (new FakeTelegram())->telegram(),
            new WebhookSecret('secret'),
            new UpdateReader(new MovingClock()),
        );
    }

    /**
     * @param array<string, mixed> $update
     */
    private function request(string|null $secret, array $update): ServerRequest
    {
        return new ServerRequest(
            'POST',
            '/telegram',
            $secret === null ? [] : ['X-Telegram-Bot-Api-Secret-Token' => $secret],
            json_encode(['update_id' => 1] + $update, JSON_THROW_ON_ERROR),
        );
    }
}
