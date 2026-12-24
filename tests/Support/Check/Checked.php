<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram\Tests\Support\Check;

use EugeneErg\Dialogs\Attributes\Result;
use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Message\Span;

#[Result('check.done')]
final readonly class Checked implements ResultInterface
{
    /**
     * @param list<string> $wrong
     */
    public function __construct(public array $wrong)
    {
    }

    public function message(): Message
    {
        return $this->wrong === []
            ? Message::text(Span::bold('All is right.'))
            : Message::text(Span::bold('Something is wrong: '), implode(', ', $this->wrong));
    }
}
