<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Hint;

/**
 * The hints of a preset: every hint its filters yielded, in the order of the filters
 *
 * @implements \IteratorAggregate<int, HintInterface>
 */
final readonly class Hints implements \IteratorAggregate, \Countable
{
    /** @var list<HintInterface> */
    private array $hints;

    /**
     * @param iterable<HintInterface> $hints
     */
    public function __construct(iterable $hints = [])
    {
        $this->hints = [...$hints];
    }

    public function with(HintInterface ...$hints): self
    {
        return new self([...$this->hints, ...$hints]);
    }

    /**
     * @param class-string<HintInterface> $class
     */
    public function without(string $class): self
    {
        return new self(array_filter($this->hints, fn (HintInterface $hint) => !$hint instanceof $class));
    }

    /**
     * The hints of the class, in order; all of them without a class
     *
     * @template T of HintInterface
     *
     * @param class-string<T>|null $class
     *
     * @return ($class is null ? list<HintInterface> : list<T>)
     */
    public function all(?string $class = null): array
    {
        if (null === $class) {
            return $this->hints;
        }

        return array_values(array_filter($this->hints, fn (HintInterface $hint) => $hint instanceof $class));
    }

    /**
     * The last hint of the class: the one closest to the preset's output
     *
     * @template T of HintInterface
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    public function latest(string $class): ?HintInterface
    {
        for ($i = count($this->hints) - 1; $i >= 0; --$i) {
            if ($this->hints[$i] instanceof $class) {
                return $this->hints[$i];
            }
        }

        return null;
    }

    /**
     * The size the preset's output has: what the source is rendered at
     */
    public function size(): ?SizeHint
    {
        return $this->latest(SizeHint::class);
    }

    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->hints);
    }

    public function count(): int
    {
        return count($this->hints);
    }
}
