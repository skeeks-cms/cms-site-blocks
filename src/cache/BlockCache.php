<?php
namespace skeeks\siteblocks\cache;

use yii\caching\CacheInterface;

final class BlockCache
{
    /** Меняется вместе с тем, что лежит в кеше. */
    private const FORMAT = 5;

    /** @var array<string, mixed> прочитанное этим блоком: одно и то же описание полей нужно ему много раз */
    private array $memo = [];
    /** Идёт сборка на снимке базы: remember() читает кеш, но не пишет. Snapshot */
    public bool $isReadOnly = false;

    public function __construct(private readonly CacheInterface $cache, private readonly int $duration) {}

    /** @return mixed false — нет */
    public function get(array $key): mixed
    {
        return $this->cache->get([self::class, self::FORMAT, $key]);
    }

    /** @param list<string> $tags */
    public function depend(array $tags): FixedTagDependency
    {
        $dependency = new FixedTagDependency(['tags' => array_values(array_unique($tags))]);
        $dependency->evaluateDependency($this->cache);

        return $dependency;
    }

    /** @param int|null $until метка времени, после которой данные уже другие */
    public function set(array $key, mixed $value, FixedTagDependency $dependency, ?int $until = null, ?int $duration = null): void
    {
        $duration = min($duration ?? $this->duration, $until === null ? PHP_INT_MAX : $until - time());
        if ($duration > 0) { // 0 в Yii — «без срока»
            $this->cache->set([self::class, self::FORMAT, $key], $value, $duration, $dependency);
        }
    }

    /** @param list<string> $tags */
    public function remember(array $key, array $tags, callable $load): mixed
    {
        $name = serialize($key);
        if (array_key_exists($name, $this->memo)) {
            return $this->memo[$name];
        }
        $value = $this->get($key);
        if ($value === false) {
            $dependency = $this->isReadOnly ? null : $this->depend($tags);
            $value = $load();
            $dependency && $this->set($key, $value, $dependency);
        }

        return $this->memo[$name] = $value;
    }
}
