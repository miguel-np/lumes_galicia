<?php

declare(strict_types=1);

namespace App\Service\OfficialData;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/** @phpstan-import-type ReadResult from XuntaRuralFeedReader */
final readonly class XuntaRuralFeedSnapshot
{
    private const string KEY = 'xunta.rural.latest';
    private const int MAX_AGE_SECONDS = 2700;

    public function __construct(
        private XuntaRuralFeedReader $reader,
        #[Autowire(service: 'cache.official_feeds')]
        private CacheItemPoolInterface $cache,
        #[Autowire(service: 'lock.official_feeds.factory')]
        private LockFactory $locks,
        private ClockInterface $clock = new NativeClock('UTC'),
    ) {
    }

    /** @return 'refreshed'|'busy' */
    public function refresh(): string
    {
        $lock = $this->locks->createLock(self::KEY, 60);
        if (!$lock->acquire()) {
            return 'busy';
        }

        try {
            $result = $this->reader->readScheduled();
            $item = $this->cache->getItem(self::KEY)->set($result)->expiresAfter(self::MAX_AGE_SECONDS);
            if (!$this->cache->save($item)) {
                throw new \RuntimeException('Xunta snapshot could not be cached.');
            }

            return 'refreshed';
        } finally {
            $lock->release();
        }
    }

    /**
     * @return ReadResult|null
     *
     * @phpstan-impure
     */
    public function current(): ?array
    {
        /** @var ReadResult|null $result */
        $result = $this->cache->getItem(self::KEY)->get();
        if (null === $result) {
            return null;
        }
        $age = $this->clock->now()->getTimestamp() - (new \DateTimeImmutable($result['retrieved_at']))->getTimestamp();

        return $age >= 0 && $age < self::MAX_AGE_SECONDS ? $result : null;
    }
}
