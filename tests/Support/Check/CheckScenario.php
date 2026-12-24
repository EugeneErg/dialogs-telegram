<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram\Tests\Support\Check;

use EugeneErg\Dialogs\Attributes\Scenario;
use EugeneErg\Dialogs\Input\Choice;
use EugeneErg\Dialogs\Input\Contact;
use EugeneErg\Dialogs\Input\Files;
use EugeneErg\Dialogs\Input\Silence;
use EugeneErg\Dialogs\Transition\Repeat;
use EugeneErg\Dialogs\Turn;

/**
 * Walks through all that a channel does, and asks the person what they see. The tests go the same way without Telegram.
 */
#[Scenario('check')]
final readonly class CheckScenario
{
    public function start(CheckStart $start): AskLook
    {
        return new AskLook();
    }

    public function look(AskLook $step, Verdict $verdict): AskNumber
    {
        return new AskNumber($verdict === Verdict::Right ? [] : ['the look']);
    }

    public function number(AskNumber $step, Choice $choice): AskFiles
    {
        return new AskFiles($choice->value === 'seven' ? $step->wrong : [...$step->wrong, 'the buttons gave ' . $choice->value]);
    }

    public function files(AskFiles $step, Files $files): AskPhone
    {
        return new AskPhone($step->wrong);
    }

    public function phone(AskPhone $step, Contact $contact, Turn $turn): AskSilence|Repeat
    {
        return $contact->person === $turn->person
            ? new AskSilence($step->wrong)
            : new Repeat('It is a phone of somebody else.');
    }

    public function noPhone(AskPhone $step, string $text): AskSilence
    {
        return new AskSilence($step->wrong);
    }

    public function silence(AskSilence $step, Silence $silence): AskLong
    {
        return new AskLong($step->wrong);
    }

    public function long(AskLong $step, Verdict $verdict): Checked
    {
        return new Checked($verdict === Verdict::Right ? $step->wrong : [...$step->wrong, 'the long text']);
    }
}
