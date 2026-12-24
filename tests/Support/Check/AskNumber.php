<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram\Tests\Support\Check;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\AfterAnswer;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Message\Option;

#[Step('check.number')]
final readonly class AskNumber implements StepInterface
{
    /**
     * @param list<string> $wrong
     */
    public function __construct(public array $wrong)
    {
    }

    public function message(): Message
    {
        return Message::text('2. The buttons of the first question are gone. Now press "Seven", or write it, or 7.')
            ->choices(...array_map(
                static fn (string $name): Option => new Option(strtolower($name), $name),
                ['One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve'],
            ))
            ->afterAnswer(AfterAnswer::ShowChosen);
    }
}
