<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram;

use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Input\Contact;
use EugeneErg\Dialogs\Input\File;
use EugeneErg\Dialogs\Input\Files;
use EugeneErg\Dialogs\Input\Location;
use EugeneErg\Dialogs\Input\Text;
use EugeneErg\Dialogs\Message\AttachmentKind;
use EugeneErg\TelegramBotApiClient\Domain\Callback\CallbackQuery;
use EugeneErg\TelegramBotApiClient\Domain\Chat\ChatUsername;
use EugeneErg\TelegramBotApiClient\Domain\File\MediaFile;
use EugeneErg\TelegramBotApiClient\Domain\File\TelegramFile;
use EugeneErg\TelegramBotApiClient\Domain\Message\Content;
use EugeneErg\TelegramBotApiClient\Domain\Message\InlineMessageId;
use EugeneErg\TelegramBotApiClient\Domain\Message\Message;
use EugeneErg\TelegramBotApiClient\Domain\Update\CallbackQueryReceived;
use EugeneErg\TelegramBotApiClient\Domain\Update\MessageReceived;
use EugeneErg\TelegramBotApiClient\Domain\Update\Update;
use Psr\Clock\ClockInterface;

use function strlen;

/**
 * Makes an event of a dialog out of an update of Telegram.
 */
final readonly class UpdateReader
{
    /**
     * Messages and presses have ids of their own, and they could be the same.
     */
    private const string PRESS = 'press ';

    private ChatUsername|null $bot;

    /**
     * @param ChatUsername|string|null $bot its username; needed in groups, to tell its commands from those of other bots
     * @param string $channel the name of the bot among the channels of dialogs
     */
    public function __construct(
        private ClockInterface $clock,
        ChatUsername|string|null $bot = null,
        private string $channel = 'telegram',
    ) {
        $this->bot = $bot === null || $bot instanceof ChatUsername ? $bot : new ChatUsername($bot);
    }

    /**
     * @internal
     *
     * @return string|null the id of the press to acknowledge; null when the event is no press
     */
    public static function pressOf(string $eventId): string|null
    {
        return str_starts_with($eventId, self::PRESS) ? substr($eventId, strlen(self::PRESS)) : null;
    }

    /**
     * @return Incoming|null null when it is nothing a person says to the bot: an edited message, a post of a channel, a
     *                       person who has joined a group
     */
    public function read(Update $update): Incoming|null
    {
        return match (true) {
            $update->event instanceof MessageReceived => $this->message($update->event->message),
            $update->event instanceof CallbackQueryReceived => $this->press($update->event->query),
            default => null,
        };
    }

    private function message(Message $message): Incoming|null
    {
        $author = $message->author();
        $command = $message->command();

        // a bot that answers a bot may do it for ever; an anonymous administrator is nobody we could ask again
        if ($author === null || $author->bot || $message->content instanceof Content\Service\ServiceEvent) {
            return null;
        }

        if ($command !== null && $this->bot !== null && !$command->isFor($this->bot)) {
            return null;
        }

        $id = (string) $message->id->value;

        return new Incoming(
            Address::of($message)->toChat($this->channel),
            $id,
            (string) $author->id->value,
            $message->sentAt,
            $this->parts($message),
            messageId: $id,
            replyTo: $message->reply?->message === null ? null : (string) $message->reply->message->id->value,
            invitation: $command?->is('start') === true && $command->arguments !== '' ? $command->arguments : null,
            language: $author->languageCode,
            album: $message->mediaGroupId?->value,
        );
    }

    private function press(CallbackQuery $query): Incoming|null
    {
        $data = $query->data();

        // a message sent in the inline mode is not of dialogs
        if ($data === null || $query->origin instanceof InlineMessageId) {
            return null;
        }

        $address = $query->origin instanceof Message ? Address::of($query->origin) : new Address($query->origin->chat()->id);

        return new Incoming(
            $address->toChat($this->channel),
            self::PRESS . $query->id->value,
            (string) $query->from->id->value,
            // Telegram does not tell when it was pressed
            $this->clock->now(),
            button: $data->value,
            language: $query->from->languageCode,
        );
    }

    /**
     * @return list<object>
     */
    private function parts(Message $message): array
    {
        $content = $message->content;

        return [match (true) {
            $content instanceof Content\Text => new Text($this->withoutAddressee($message)),
            $content instanceof Content\Photo => $this->files(
                AttachmentKind::Image,
                $content->sizes->largest(),
                $message,
            ),
            $content instanceof Content\Video => $this->files(AttachmentKind::Video, $content->video->file, $message),
            $content instanceof Content\Animation => $this->files(AttachmentKind::Video, $content->animation->file, $message),
            $content instanceof Content\LivePhoto => $this->files(AttachmentKind::Video, $content->livePhoto->file, $message),
            $content instanceof Content\VideoNote => $this->files(AttachmentKind::Video, $content->videoNote, $message),
            $content instanceof Content\Audio => $this->files(AttachmentKind::Audio, $content->audio->file, $message),
            $content instanceof Content\Voice => $this->files(
                AttachmentKind::Audio,
                $content->voice,
                $message,
                $content->voice->mimeType,
            ),
            $content instanceof Content\Document => $this->files(AttachmentKind::Document, $content->document->file, $message),
            $content instanceof Content\Contact => new Contact(
                $content->phoneNumber,
                trim($content->firstName . ' ' . $content->lastName),
                $content->userId === null ? null : (string) $content->userId->value,
            ),
            $content instanceof Content\Location => new Location($content->point->latitude, $content->point->longitude),
            // a sticker, a poll, a venue: a scenario may have a method for it, by the class of the client
            default => $content,
        }];
    }

    private function files(
        AttachmentKind $kind,
        TelegramFile $file,
        Message $message,
        string|null $type = null,
    ): Files {
        $info = $file->info();

        return new Files([new File(
            $kind,
            $info->id->value,
            $file instanceof MediaFile ? $file->name : null,
            $file instanceof MediaFile ? $file->mimeType : $type,
            $info->size,
        )], $this->caption($message));
    }

    private function caption(Message $message): string
    {
        $content = $message->content;

        return $content instanceof Content\LivePhoto ? $content->caption->value ?? '' : $message->text()->value ?? '';
    }

    /**
     * "/order@my_bot" is what Telegram writes in a group for "/order".
     */
    private function withoutAddressee(Message $message): string
    {
        $text = $message->text()->value ?? '';

        return $message->command()?->addressee === null ? $text : (string) preg_replace('~^(/\\w+)@\\w+~', '$1', $text);
    }
}
