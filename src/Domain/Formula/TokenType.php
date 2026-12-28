<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Formula;

enum TokenType
{
    case Number;
    case Identifier;
    case Operator;
    case OpeningParenthesis;
    case ClosingParenthesis;
    case Comma;
    case End;
}
