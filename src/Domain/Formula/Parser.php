<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Domain\Formula;

use DrSoftFr\Module\KitBuilder\Domain\Exception\Formula\FormulaException;
use DrSoftFr\Module\KitBuilder\Domain\Exception\Number\NumberOverflowException;
use DrSoftFr\Module\KitBuilder\Domain\Formula\Node\FunctionNode;
use DrSoftFr\Module\KitBuilder\Domain\Formula\Node\LineQuantityNode;
use DrSoftFr\Module\KitBuilder\Domain\Formula\Node\NegationNode;
use DrSoftFr\Module\KitBuilder\Domain\Formula\Node\Node;
use DrSoftFr\Module\KitBuilder\Domain\Formula\Node\NumberNode;
use DrSoftFr\Module\KitBuilder\Domain\Formula\Node\OperationNode;
use DrSoftFr\Module\KitBuilder\Domain\Formula\Node\ParameterNode;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Number\Rational;

/**
 * Recursive descent parser:
 *
 *   sum     = product (("+" | "-") product)*
 *   product = unary (("*" | "/") unary)*
 *   unary   = "-" unary | primary
 *   primary = number | "(" sum ")" | parameter | "line" "(" line code ")" | function "(" sum ("," sum)* ")"
 */
final class Parser
{
    public const LINE_FUNCTION = 'line';

    /**
     * @var Token[]
     */
    private array $tokens = [];

    private int $index = 0;

    /**
     * @var array<string, int>
     */
    private array $parameterPositions = [];

    /**
     * @var array<string, int>
     */
    private array $linePositions = [];

    /**
     * Names a parameter cannot use as its code.
     *
     * @return string[]
     */
    public static function reservedNames(): array
    {
        return [self::LINE_FUNCTION, ...array_keys(FunctionNode::ARGUMENT_COUNTS)];
    }

    /**
     * @throws FormulaException
     */
    public function parse(string $source): Formula
    {
        if ('' === trim($source)) {
            throw new FormulaException(FormulaError::Empty, 'The formula is empty');
        }

        if (strlen($source) > Formula::MAX_LENGTH) {
            throw new FormulaException(
                FormulaError::TooLong,
                sprintf('The formula is longer than %d characters', Formula::MAX_LENGTH),
                null,
                ['max' => Formula::MAX_LENGTH]
            );
        }

        $this->tokens = (new Tokenizer())->tokenize($source);
        $this->index = 0;
        $this->parameterPositions = [];
        $this->linePositions = [];

        $root = $this->sum();
        $this->expect(TokenType::End);

        return new Formula($root, $this->parameterPositions, $this->linePositions);
    }

    private function sum(): Node
    {
        $left = $this->product();

        while ($this->current()->isOperator('+', '-')) {
            $operator = $this->advance();
            $left = new OperationNode($operator->text, $left, $this->product(), $operator->position);
        }

        return $left;
    }

    private function product(): Node
    {
        $left = $this->unary();

        while ($this->current()->isOperator('*', '/')) {
            $operator = $this->advance();
            $left = new OperationNode($operator->text, $left, $this->unary(), $operator->position);
        }

        return $left;
    }

    private function unary(): Node
    {
        if ($this->current()->isOperator('-')) {
            $this->advance();

            return new NegationNode($this->unary());
        }

        return $this->primary();
    }

    private function primary(): Node
    {
        $token = $this->advance();

        switch ($token->type) {
            case TokenType::Number:
                try {
                    return new NumberNode(Rational::fromString($token->text));
                } catch (NumberOverflowException) {
                    throw new FormulaException(FormulaError::NumberTooLarge, 'The number is too large', $token->position);
                }
            case TokenType::OpeningParenthesis:
                $node = $this->sum();
                $this->expect(TokenType::ClosingParenthesis);

                return $node;
            case TokenType::Identifier:
                if (TokenType::OpeningParenthesis === $this->current()->type) {
                    return self::LINE_FUNCTION === $token->text ? $this->lineQuantity() : $this->functionCall($token);
                }

                $this->parameterPositions[$token->text] ??= $token->position;

                return new ParameterNode($token->text, $token->position);
            default:
                throw $this->unexpected($token);
        }
    }

    private function lineQuantity(): Node
    {
        $this->expect(TokenType::OpeningParenthesis);
        $code = $this->advance();

        if (TokenType::Identifier !== $code->type) {
            throw new FormulaException(FormulaError::LineCodeExpected, 'line() needs the code of a line', $code->position);
        }

        $this->expect(TokenType::ClosingParenthesis);
        $this->linePositions[$code->text] ??= $code->position;

        return new LineQuantityNode($code->text, $code->position);
    }

    private function functionCall(Token $name): Node
    {
        if (!isset(FunctionNode::ARGUMENT_COUNTS[$name->text])) {
            throw new FormulaException(
                FormulaError::UnknownFunction,
                sprintf('Unknown function "%s"', $name->text),
                $name->position,
                ['function' => $name->text]
            );
        }

        $this->expect(TokenType::OpeningParenthesis);
        $arguments = [];

        if (TokenType::ClosingParenthesis !== $this->current()->type) {
            $arguments[] = $this->sum();

            while (TokenType::Comma === $this->current()->type) {
                $this->advance();
                $arguments[] = $this->sum();
            }
        }

        $this->expect(TokenType::ClosingParenthesis);

        [$minimum, $maximum] = FunctionNode::ARGUMENT_COUNTS[$name->text];
        $count = count($arguments);

        if ($count < $minimum || (null !== $maximum && $count > $maximum)) {
            throw new FormulaException(
                FormulaError::ArgumentCount,
                null === $maximum
                    ? sprintf('%s() needs at least %d values, %d given', $name->text, $minimum, $count)
                    : sprintf('%s() needs %d value, %d given', $name->text, $minimum, $count),
                $name->position,
                ['function' => $name->text, 'expected' => $minimum, 'given' => $count]
            );
        }

        return new FunctionNode($name->text, $arguments);
    }

    private function current(): Token
    {
        return $this->tokens[$this->index];
    }

    /**
     * Returns the current token and moves to the next one. The End token is never passed.
     */
    private function advance(): Token
    {
        $token = $this->tokens[$this->index];

        if (TokenType::End !== $token->type) {
            ++$this->index;
        }

        return $token;
    }

    private function expect(TokenType $type): void
    {
        $token = $this->advance();

        if ($type !== $token->type) {
            throw $this->unexpected($token);
        }
    }

    private function unexpected(Token $token): FormulaException
    {
        return TokenType::End === $token->type
            ? new FormulaException(FormulaError::UnexpectedEnd, 'The formula is not complete', $token->position)
            : new FormulaException(
                FormulaError::UnexpectedToken,
                sprintf('Unexpected "%s"', $token->text),
                $token->position,
                ['token' => $token->text]
            );
    }
}
