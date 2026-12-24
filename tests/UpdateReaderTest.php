<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram\Tests;

use DateTimeImmutable;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Input\Contact;
use EugeneErg\Dialogs\Input\File;
use EugeneErg\Dialogs\Input\Files;
use EugeneErg\Dialogs\Input\Location;
use EugeneErg\Dialogs\Input\Text;
use EugeneErg\Dialogs\Message\AttachmentKind;
use EugeneErg\DialogsTelegram\Tests\Support\MovingClock;
use EugeneErg\DialogsTelegram\UpdateReader;
use EugeneErg\TelegramBotApiClient\Domain\Message\Content\Sticker;
use EugeneErg\TelegramBotApiClient\Testing\FakeTelegram;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class UpdateReaderTest extends TestCase
{
    private const array ANN = ['id' => 42, 'is_bot' => false, 'first_name' => 'Ann', 'language_code' => 'pt-br'];

    private FakeTelegram $telegram;

    private MovingClock $clock;

    protected function setUp(): void
    {
        $this->telegram = new FakeTelegram();
        $this->clock = new MovingClock();
    }

    #[Test]
    public function aMessage(): void
    {
        $message = $this->message(['text' => 'Main street, 5', 'reply_to_message' => [
            'message_id' => 16, 'date' => 1, 'text' => 'Where to?', 'chat' => ['id' => 42, 'type' => 'private', 'first_name' => 'Ann'],
        ]]);

        $this->assertEquals(new Incoming(
            new Chat('telegram', '42'),
            '17',
            '42',
            new DateTimeImmutable('@1767225600'),
            [new Text('Main street, 5')],
            messageId: '17',
            replyTo: '16',
            language: 'pt-br',
        ), $message);
    }

    #[Test]
    public function aPress(): void
    {
        $update = $this->telegram->update(['callback_query' => [
            'id' => '900', 'from' => self::ANN, 'chat_instance' => 'x', 'data' => 'mark:1',
            'message' => ['message_id' => 16, 'date' => 1, 'text' => '?', 'chat' => ['id' => 42, 'type' => 'private', 'first_name' => 'Ann']],
        ]]);
        $message = $this->reader()->read($update);

        $this->assertEquals(new Incoming(
            new Chat('telegram', '42'),
            'press 900',
            '42',
            $this->clock->now(),
            button: 'mark:1',
            language: 'pt-br',
        ), $message);
        $this->assertSame('900', UpdateReader::pressOf($message->eventId ?? ''));
        $this->assertNull(UpdateReader::pressOf('17'));
    }

    /**
     * In a topic of a forum the button is in the topic too.
     */
    #[Test]
    public function aPressInATopic(): void
    {
        $update = $this->telegram->update(['callback_query' => [
            'id' => '900', 'from' => self::ANN, 'chat_instance' => 'x', 'data' => 'mark:1',
            'message' => [
                'message_id' => 16, 'date' => 1, 'text' => '?', 'message_thread_id' => 7, 'is_topic_message' => true,
                'chat' => ['id' => -5, 'type' => 'supergroup', 'title' => 'Forum'],
            ],
        ]]);

        $this->assertSame('-5/7', $this->reader()->read($update)?->chat->address);
    }

    /**
     * @param array<string, mixed> $message
     */
    #[Test]
    #[DataProvider('providePartsCases')]
    public function parts(array $message, object $part): void
    {
        $this->assertEquals([$part], $this->message($message)?->parts);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, object}>
     */
    public static function providePartsCases(): iterable
    {
        $file = ['file_id' => 'F', 'file_unique_id' => 'U', 'file_size' => 9];
        $video = [...$file, 'width' => 1, 'height' => 1, 'duration' => 1];

        yield 'the largest photo' => [
            ['caption' => 'My table', 'photo' => [
                ['file_id' => 'big', 'file_unique_id' => 'b', 'width' => 90, 'height' => 90, 'file_size' => 5],
                ['file_id' => 'small', 'file_unique_id' => 's', 'width' => 9, 'height' => 9],
            ]],
            new Files([new File(AttachmentKind::Image, 'big', size: 5)], 'My table'),
        ];

        yield 'a document' => [
            ['document' => [...$file, 'file_name' => 'a.pdf', 'mime_type' => 'application/pdf']],
            new Files([new File(AttachmentKind::Document, 'F', 'a.pdf', 'application/pdf', 9)]),
        ];

        yield 'a video' => [
            ['video' => [...$video, 'mime_type' => 'video/mp4']],
            new Files([new File(AttachmentKind::Video, 'F', null, 'video/mp4', 9)]),
        ];

        yield 'a round video' => [
            ['video_note' => [...$file, 'length' => 1, 'duration' => 1]],
            new Files([new File(AttachmentKind::Video, 'F', size: 9)]),
        ];

        yield 'music' => [
            ['caption' => 'My song', 'audio' => [...$file, 'duration' => 1, 'file_name' => 'a.mp3']],
            new Files([new File(AttachmentKind::Audio, 'F', 'a.mp3', null, 9)], 'My song'),
        ];

        yield 'a voice' => [
            ['voice' => [...$file, 'duration' => 1, 'mime_type' => 'audio/ogg']],
            new Files([new File(AttachmentKind::Audio, 'F', null, 'audio/ogg', 9)]),
        ];

        yield 'a contact of one\'s own' => [
            ['contact' => ['phone_number' => '+1', 'first_name' => 'Ann', 'last_name' => 'Lee', 'user_id' => 42]],
            new Contact('+1', 'Ann Lee', '42'),
        ];

        yield 'a contact of another' => [
            ['contact' => ['phone_number' => '+1', 'first_name' => 'Bob']],
            new Contact('+1', 'Bob'),
        ];

        yield 'a place' => [['location' => ['latitude' => 1.5, 'longitude' => 2.5]], new Location(1.5, 2.5)];
    }

    /**
     * Dialogs know no stickers, and a scenario may: by the class of the client.
     */
    #[Test]
    public function whatDialogsDoNotKnow(): void
    {
        $message = $this->message(['sticker' => [
            'file_id' => 'F', 'file_unique_id' => 'U', 'type' => 'regular', 'width' => 1, 'height' => 1,
            'is_animated' => false, 'is_video' => false, 'emoji' => '👍',
        ]]);

        $this->assertInstanceOf(Sticker::class, $message->parts[0] ?? null);
    }

    #[Test]
    public function anAlbum(): void
    {
        $photo = ['photo' => [['file_id' => 'F', 'file_unique_id' => 'U', 'width' => 1, 'height' => 1]]];

        $this->assertSame('A1', $this->message($photo + ['media_group_id' => 'A1'])?->album);
        $this->assertNull($this->message($photo)?->album);
    }

    #[Test]
    public function anInvitation(): void
    {
        $this->assertSame('c0de', $this->command('/start c0de')?->invitation);
        $this->assertNull($this->command('/start')?->invitation);
        $this->assertNull($this->command('/order c0de')?->invitation);
    }

    #[Test]
    public function commandsInAGroup(): void
    {
        $this->assertSame('/order now', $this->command('/order@My_Bot now', -5)?->text(), 'as in a private chat');
        $this->assertNull($this->command('/order@other_bot', -5));
        $this->assertSame('/order', $this->command('/order@other_bot', -5, new UpdateReader($this->clock))?->text());
    }

    /**
     * @param array<string, mixed> $update
     */
    #[Test]
    #[DataProvider('provideNobodySpeaksToUsCases')]
    public function nobodySpeaksToUs(array $update): void
    {
        $this->assertNull($this->reader()->read($this->telegram->update($update)));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideNobodySpeaksToUsCases(): iterable
    {
        $group = ['chat' => ['id' => -5, 'type' => 'supergroup', 'title' => 'Group'], 'date' => 1];

        yield 'an edited message' => [['edited_message' => $group + ['text' => 'Hi', 'from' => self::ANN]]];

        yield 'a post of a channel' => [['channel_post' => ['text' => 'Hi', 'date' => 1, 'chat' => ['id' => -6, 'type' => 'channel', 'title' => 'C']]]];

        yield 'another bot' => [['message' => $group + ['text' => 'Hi', 'from' => ['id' => 5, 'is_bot' => true, 'first_name' => 'B']]]];

        yield 'an administrator without a name' => [['message' => $group + [
            'text' => 'Hi',
            'from' => ['id' => 1087968824, 'is_bot' => true, 'first_name' => 'Group'],
            'sender_chat' => $group['chat'],
        ]]];

        yield 'somebody has joined' => [['message' => $group + ['from' => self::ANN, 'new_chat_members' => [self::ANN]]]];

        yield 'a button of an inline message' => [['callback_query' => [
            'id' => '1', 'from' => self::ANN, 'chat_instance' => 'x', 'data' => 'd', 'inline_message_id' => 'i',
        ]]];

        yield 'a game' => [['callback_query' => [
            'id' => '1', 'from' => self::ANN, 'chat_instance' => 'x', 'game_short_name' => 'snake', 'message' => $group + ['text' => '?'],
        ]]];
    }

    private function reader(): UpdateReader
    {
        return new UpdateReader($this->clock, '@my_bot');
    }

    /**
     * @param array<string, mixed> $message
     */
    private function message(array $message): Incoming|null
    {
        return $this->reader()->read($this->telegram->update(['message' => $message + [
            'message_id' => 17,
            'date' => 1767225600,
            'from' => self::ANN,
            'chat' => ['id' => 42, 'type' => 'private', 'first_name' => 'Ann'],
        ]]));
    }

    private function command(string $text, int|null $chat = null, UpdateReader|null $reader = null): Incoming|null
    {
        return ($reader ?? $this->reader())->read($this->telegram->textMessage($text, chatId: $chat));
    }
}
