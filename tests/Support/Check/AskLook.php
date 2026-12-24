<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram\Tests\Support\Check;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;
use EugeneErg\Dialogs\Message\Span;

#[Step('check.look')]
final readonly class AskLook implements StepInterface
{
    public function message(): Message
    {
        return Message::text('1. 😀👨‍👩‍👧 ', Span::bold('bold'), ', ', Span::italic('italic'), ', ', Span::code('code'), ', ', Span::link('a link', 'https://core.telegram.org'), ', <b>no markup</b>, *none*.')
            ->paragraph('Each of the words looks as it says, there is no preview of the site, and two buttons stand side by side above "Bot API".')
            ->choices(...Verdict::cases())
            ->link('Bot API', 'https://core.telegram.org/bots/api');
    }
}
