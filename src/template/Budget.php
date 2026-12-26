<?php
namespace skeeks\siteblocks\template;

/** Расход показа. У блока свой предел, а расход идёт ещё и в общий счёт страницы ($page). */
final class Budget
{
    public int $steps = 0;
    public int $bytes = 0;
    private float $deadline = 0;
    private float $spent = 0;
    private float $started = 0;

    public function __construct(public readonly Limits $limits = new Limits, private readonly ?self $page = null) {}

    public function start(): void
    {
        $this->started = microtime(true);
        $this->deadline = $this->started + $this->limits->seconds - $this->spent;
        $this->page?->start();
    }

    public function stop(): void
    {
        $this->spent += microtime(true) - $this->started;
        $this->page?->stop();
    }

    public function isFull(): bool
    {
        return $this->steps > $this->limits->steps || $this->bytes > $this->limits->outputBytes || $this->spent > $this->limits->seconds;
    }

    public function steps(int $count): void
    {
        $this->steps += $count;
        if ($this->steps > $this->limits->steps) {
            throw new LimitError('limit.steps', "Шаблон делает слишком много шагов: больше {$this->limits->steps}");
        }
        if (microtime(true) > $this->deadline) {
            throw new LimitError('limit.time', "Шаблон работает дольше {$this->limits->seconds} с");
        }
        $this->page?->steps($count);
    }

    public function bytes(int $count): void
    {
        $this->bytes += $count;
        if ($this->bytes > $this->limits->outputBytes) {
            throw new LimitError('limit.output', "Слишком большой результат: больше {$this->limits->outputBytes} байт");
        }
        $this->page?->bytes($count);
    }
}
