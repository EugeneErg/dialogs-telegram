<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram\Tests\Support\Check;

use EugeneErg\Dialogs\Contracts\LabelInterface;

enum Verdict: string implements LabelInterface
{
    case Right = 'right';
    case Wrong = 'wrong';

    public function label(): string
    {
        return $this === self::Right ? 'It is so' : 'No, it is not';
    }
}
