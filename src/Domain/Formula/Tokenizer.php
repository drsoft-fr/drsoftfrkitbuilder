<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Formula;

use DrSoftFr\Module\KitBuilder\Domain\Exception\Formula\FormulaException;

final class Tokenizer
{
    private const PATTERN = '/\G(?:(?<space>[ \t\r\n]+)|(?<number>\d+(?:\.\d+)?)|(?<identifier>[A-Za-z_][A-Za-z0-9_]*)|(?<symbol>[-+*\/(),]))/';

    /**
     * @return Token[] Always ends with an End token
     */
    public function tokenize(string $source): array
    {
        $tokens = [];
        $offset = 0;
        $length = strlen($source);

        while ($offset < $length) {
            if (1 !== preg_match(self::PATTERN, $source, $match, PREG_UNMATCHED_AS_NULL, $offset)) {
                throw $this->unexpectedCharacter($source, $offset);
            }

            if (null !== $match['number']) {
                $tokens[] = new Token(TokenType::Number, $match['number'], $offset);
            } elseif (null !== $match['identifier']) {
                $tokens[] = new Token(TokenType::Identifier, $match['identifier'], $offset);
            } elseif (null !== $match['symbol']) {
                $tokens[] = new Token($this->symbolType($match['symbol']), $match['symbol'], $offset);
            }

            $offset += strlen((string) $match[0]);
        }

        $tokens[] = new Token(TokenType::End, '', $length);

        return $tokens;
    }

    private function symbolType(string $symbol): TokenType
    {
        return match ($symbol) {
            '(' => TokenType::OpeningParenthesis,
            ')' => TokenType::ClosingParenthesis,
            ',' => TokenType::Comma,
            default => TokenType::Operator,
        };
    }

    /**
     * Everything before the first refused character is ASCII, so the byte offset is also the
     * character offset; the refused character itself may be made of several bytes.
     */
    private function unexpectedCharacter(string $source, int $offset): FormulaException
    {
        $character = 1 === preg_match('/^./us', substr($source, $offset), $match) ? $match[0] : '?';

        return new FormulaException(
            FormulaError::UnexpectedCharacter,
            sprintf('Unexpected character "%s"', $character),
            $offset,
            ['character' => $character]
        );
    }
}
