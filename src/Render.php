<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram;

use EugeneErg\Dialogs\Channel\Button;
use EugeneErg\Dialogs\Channel\Outgoing;
use EugeneErg\Dialogs\Message\Attachment;
use EugeneErg\Dialogs\Message\AttachmentKind;
use EugeneErg\Dialogs\Message\Span;
use EugeneErg\Dialogs\Message\Style;
use EugeneErg\TelegramBotApiClient\Domain\File\FileId;
use EugeneErg\TelegramBotApiClient\Domain\File\FileSource;
use EugeneErg\TelegramBotApiClient\Domain\File\LocalFile;
use EugeneErg\TelegramBotApiClient\Domain\File\RemoteFile;
use EugeneErg\TelegramBotApiClient\Domain\Keyboard\Inline\CallbackButton;
use EugeneErg\TelegramBotApiClient\Domain\Keyboard\Inline\InlineButton;
use EugeneErg\TelegramBotApiClient\Domain\Keyboard\Inline\InlineKeyboard;
use EugeneErg\TelegramBotApiClient\Domain\Keyboard\Inline\UrlButton;
use EugeneErg\TelegramBotApiClient\Domain\Message\LinkPreviewOptions;
use EugeneErg\TelegramBotApiClient\Domain\Message\Outgoing\AudioMessage;
use EugeneErg\TelegramBotApiClient\Domain\Message\Outgoing\DocumentMessage;
use EugeneErg\TelegramBotApiClient\Domain\Message\Outgoing\OutgoingContent;
use EugeneErg\TelegramBotApiClient\Domain\Message\Outgoing\PhotoMessage;
use EugeneErg\TelegramBotApiClient\Domain\Message\Outgoing\TextMessage;
use EugeneErg\TelegramBotApiClient\Domain\Message\Outgoing\VideoMessage;
use EugeneErg\TelegramBotApiClient\Domain\Shared\Url;
use EugeneErg\TelegramBotApiClient\Domain\Text\Entity\Bold;
use EugeneErg\TelegramBotApiClient\Domain\Text\Entity\Code;
use EugeneErg\TelegramBotApiClient\Domain\Text\Entity\Italic;
use EugeneErg\TelegramBotApiClient\Domain\Text\Entity\TextLink;
use EugeneErg\TelegramBotApiClient\Domain\Text\FormattedText;
use EugeneErg\TelegramBotApiClient\Domain\Text\MessageText;

use function count;
use function strlen;

/**
 * What a message of dialogs looks like in Telegram.
 *
 * @internal
 */
final readonly class Render
{
    /**
     * How many letters of labels a row of a phone holds, and what a button adds to its label.
     */
    private const int ROW = 36;

    private const int EDGES = 4;

    private const int IN_ROW = 4;

    public static function content(Outgoing $message): OutgoingContent
    {
        $text = self::text($message->spans);

        if ($message->attachment === null) {
            return new TextMessage($text ?? $message->plain(), LinkPreviewOptions::disabled());
        }

        $file = self::file($message->attachment);

        return match ($message->attachment->kind) {
            AttachmentKind::Image => new PhotoMessage($file, $text),
            AttachmentKind::Video => new VideoMessage($file, $text, supportsStreaming: true),
            AttachmentKind::Audio => new AudioMessage($file, $text),
            AttachmentKind::Document => new DocumentMessage($file, $text),
        };
    }

    /**
     * The look goes beside the text and not inside it: there is nothing to escape.
     *
     * @param list<Span> $spans
     */
    public static function text(array $spans): MessageText|null
    {
        $text = '';
        $entities = [];
        $offset = 0;

        foreach ($spans as $span) {
            $text .= $span->text;
            $length = FormattedText::utf16Length($span->text);

            if ($length === 0) {
                continue;
            }

            $entity = match ($span->style) {
                Style::Plain => null,
                Style::Bold => new Bold($offset, $length),
                Style::Italic => new Italic($offset, $length),
                Style::Code => new Code($offset, $length),
            };

            if ($entity !== null) {
                $entities[] = $entity;
            }

            if ($span->url !== null) {
                $entities[] = new TextLink($offset, $length, new Url($span->url));
            }

            $offset += $length;
        }

        return trim($text) === '' ? null : MessageText::withEntities($text, ...$entities);
    }

    /**
     * Short answers stand side by side, from left to right. Each link has a row of its own.
     *
     * @param list<Button> $buttons
     */
    public static function keyboard(array $buttons): InlineKeyboard|null
    {
        $answers = $links = [];
        $longest = 1;

        foreach ($buttons as $button) {
            if ($button->url !== null) {
                $links[] = [new UrlButton($button->label, $button->url)];
            } elseif ($button->mark !== null) {
                $answers[] = new CallbackButton($button->label, $button->mark);
                $longest = max($longest, mb_strwidth($button->label));
            }
        }

        $inRow = max(1, min(self::IN_ROW, intdiv(self::ROW, $longest + self::EDGES)));

        /** @var list<list<InlineButton>> $rows */
        $rows = [...array_chunk($answers, $inRow), ...$links];

        return count($rows) === 0 ? null : new InlineKeyboard(...$rows);
    }

    /**
     * A URL Telegram takes itself, a path is uploaded, anything else is an id of a file Telegram has already. No id has a
     * slash or a dot in it.
     */
    private static function file(Attachment $attachment): FileSource
    {
        $source = $attachment->source;

        return match (true) {
            preg_match('~^https?://~i', $source) === 1 => new RemoteFile($source),
            strcspn($source, '/\\.') < strlen($source) => LocalFile::fromPath($source, $attachment->name),
            default => new FileId($source),
        };
    }
}
