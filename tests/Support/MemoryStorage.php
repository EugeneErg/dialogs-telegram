<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram\Tests\Support;

use DateTimeImmutable;
use EugeneErg\Dialogs\Channel\Reason;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Contracts\OutboxStorageInterface;
use EugeneErg\Dialogs\Contracts\StorageInterface;
use EugeneErg\Dialogs\Storage\DialogRecord;
use EugeneErg\Dialogs\Storage\EditRecord;
use EugeneErg\Dialogs\Storage\InvitationRecord;
use EugeneErg\Dialogs\Storage\MessageRecord;
use Throwable;

use function array_slice;
use function in_array;

/**
 * For one process, until it stops: tests and the example. Not for people.
 */
final class MemoryStorage implements OutboxStorageInterface, StorageInterface
{
    /**
     * @var array<string, true>
     */
    private array $events = [];

    /**
     * @var array<string, int>
     */
    private array $failures = [];

    /**
     * @var array<string, DialogRecord> the last saved is the last
     */
    private array $dialogs = [];

    /**
     * @var array<string, MessageRecord>
     */
    private array $messages = [];

    /**
     * @var array<string, DateTimeImmutable> when a message or an edit may be taken
     */
    private array $hidden = [];

    /**
     * @var array<string, string|null> what was chosen
     */
    private array $edits = [];

    /**
     * @var array<string, Reason>
     */
    private array $refused = [];

    /**
     * @var array<string, InvitationRecord>
     */
    private array $invitations = [];

    public function atomically(Chat $chat, callable $work): mixed
    {
        $before = [$this->events, $this->dialogs, $this->messages, $this->edits, $this->invitations];

        try {
            return $work();
        } catch (Throwable $exception) {
            [$this->events, $this->dialogs, $this->messages, $this->edits, $this->invitations] = $before;

            throw $exception;
        }
    }

    public function remember(Chat $chat, string $eventId, DateTimeImmutable $now): bool
    {
        $key = $this->key($chat, $eventId);
        $isNew = !isset($this->events[$key]);
        $this->events[$key] = true;

        return $isNew;
    }

    public function countFailure(Chat $chat, string $eventId, DateTimeImmutable $now): int
    {
        $key = $this->key($chat, $eventId);

        return $this->failures[$key] = ($this->failures[$key] ?? 0) + 1;
    }

    public function findDialog(string $id): DialogRecord|null
    {
        return $this->dialogs[$id] ?? null;
    }

    public function findActive(Chat $chat): array
    {
        return array_values(array_filter(
            array_reverse($this->dialogs),
            static fn (DialogRecord $dialog): bool => $dialog->isActive() && $dialog->chat->isEqual($chat),
        ));
    }

    public function saveDialog(DialogRecord $dialog): void
    {
        unset($this->dialogs[$dialog->id]);
        $this->dialogs[$dialog->id] = $dialog;
    }

    public function findSilent(DateTimeImmutable $now, int $limit): array
    {
        $silent = array_filter(
            $this->dialogs,
            static fn (DialogRecord $dialog): bool => $dialog->remindAt !== null && $dialog->remindAt <= $now,
        );
        uasort($silent, static fn (DialogRecord $a, DialogRecord $b): int => $a->remindAt <=> $b->remindAt);

        return array_slice(array_keys($silent), 0, $limit);
    }

    public function setReminder(string $dialogId, DateTimeImmutable|null $at): void
    {
        $dialog = $this->dialogs[$dialogId] ?? null;

        if ($dialog !== null) {
            $this->dialogs[$dialogId] = new DialogRecord(
                $dialog->id,
                $dialog->chat,
                $dialog->person,
                $dialog->scenario,
                $dialog->number,
                $dialog->state,
                $dialog->result,
                $dialog->createdAt,
                $dialog->askedAt,
                $at,
                $dialog->reminders,
                $dialog->undelivered,
                $dialog->user,
                $dialog->waiting,
                $dialog->language,
            );
        }
    }

    public function findMessage(string $id): MessageRecord|null
    {
        return $this->messages[$id] ?? null;
    }

    public function findSent(Chat $chat, string $sentId): MessageRecord|null
    {
        foreach ($this->messages as $message) {
            if ($message->chat->isEqual($chat) && in_array($sentId, $message->sentIds, true)) {
                return $message;
            }
        }

        return null;
    }

    public function findQuestion(string $dialogId, int $number): array
    {
        return array_values(array_filter(
            $this->messages,
            static fn (MessageRecord $message): bool => $message->dialogId === $dialogId && $message->number === $number,
        ));
    }

    public function addMessage(MessageRecord $message): void
    {
        $this->messages[$message->id] = $message;
    }

    public function addEdit(string $messageId, string|null $chosen): void
    {
        $this->edits[$messageId] = $chosen;
    }

    public function addInvitation(InvitationRecord $invitation): void
    {
        $this->invitations[$invitation->hash] = $invitation;
    }

    public function takeInvitation(string $hash, DateTimeImmutable $now): InvitationRecord|null
    {
        $invitation = $this->invitations[$hash] ?? null;
        unset($this->invitations[$hash]);

        return $invitation !== null && $invitation->expiresAt > $now ? $invitation : null;
    }

    public function lease(DateTimeImmutable $now, DateTimeImmutable $until, Chat|null $chat): MessageRecord|null
    {
        $busy = [];

        foreach ($this->messages as $message) {
            $address = $this->key($message->chat, '');

            if ($message->finishedAt !== null || isset($busy[$address]) || $chat?->isEqual($message->chat) === false) {
                continue;
            }

            $busy[$address] = true;

            if (($this->hidden[$message->id] ?? $now) <= $now) {
                $this->hidden[$message->id] = $until;

                return $message;
            }
        }

        return null;
    }

    public function addSent(string $id, string $sentId, DateTimeImmutable $now): void
    {
        $this->change($id, [...$this->messages[$id]->sentIds ?? [], $sentId]);
    }

    public function postpone(string $id, DateTimeImmutable $until): void
    {
        $this->hidden[$id] = $until;
    }

    public function finish(string $id, Reason|null $reason, DateTimeImmutable $now): void
    {
        $this->change($id, finishedAt: $now);

        if ($reason !== null) {
            $this->refused[$id] = $reason;
        }
    }

    public function leaseEdit(DateTimeImmutable $now, DateTimeImmutable $until, Chat|null $chat): EditRecord|null
    {
        foreach ($this->edits as $id => $chosen) {
            $message = $this->messages[$id] ?? null;

            if ($message?->finishedAt !== null
                && !isset($this->refused[$id])
                && $chat?->isEqual($message->chat) !== false
                && ($this->hidden['edit ' . $id] ?? $now) <= $now
            ) {
                $this->hidden['edit ' . $id] = $until;

                return new EditRecord($message, $chosen);
            }
        }

        return null;
    }

    public function postponeEdit(string $id, DateTimeImmutable $until): void
    {
        $this->hidden['edit ' . $id] = $until;
    }

    public function finishEdit(string $id, DateTimeImmutable $now): void
    {
        unset($this->edits[$id]);
    }

    /**
     * @param list<string>|null $sentIds
     */
    private function change(string $id, array|null $sentIds = null, DateTimeImmutable|null $finishedAt = null): void
    {
        $message = $this->messages[$id] ?? null;

        if ($message !== null) {
            $this->messages[$id] = new MessageRecord(
                $message->id,
                $message->chat,
                $message->dialogId,
                $message->number,
                $message->name,
                $message->source,
                $message->content,
                $message->createdAt,
                $message->replyTo,
                $sentIds ?? $message->sentIds,
                $finishedAt ?? $message->finishedAt,
            );
        }
    }

    private function key(Chat $chat, string $id): string
    {
        return $chat->channel . '|' . $chat->address . '|' . $id;
    }
}
