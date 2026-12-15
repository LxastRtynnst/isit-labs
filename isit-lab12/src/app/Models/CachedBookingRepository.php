<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Cache;

final class CachedBookingRepository extends BookingRepository
{
    private const VERSION = 'bookings:version';

    public function find(int $id): ?array
    {
        return Cache::remember("bookings:item:$id", 60, fn() => parent::find($id));
    }

    public function search(string $status, ?int $areaId, string $q, string $sort, ?int $limit = null, int $offset = 0): array
    {
        $version = Cache::version(self::VERSION);
        $params = json_encode([$status, $areaId, $q, $sort, $limit, $offset], JSON_THROW_ON_ERROR);
        $key = "bookings:list:v$version:" . hash('sha256', $params);

        return Cache::remember($key, 60, fn() => parent::search($status, $areaId, $q, $sort, $limit, $offset));
    }

    public function byArea(int $areaId): array
    {
        return $this->search('', $areaId, '', '');
    }

    public function summary(): array
    {
        return Cache::remember('reports:bookings', 120, fn() => parent::summary());
    }

    public function add(array $data): array
    {
        $booking = parent::add($data);
        $this->invalidate($booking['id']);
        return $booking;
    }

    public function update(int $id, array $data): ?array
    {
        $booking = parent::update($id, $data);
        if ($booking !== null) {
            $this->invalidate($id);
        }
        return $booking;
    }

    public function delete(int $id): bool
    {
        $deleted = parent::delete($id);
        if ($deleted) {
            $this->invalidate($id);
        }
        return $deleted;
    }

    private function invalidate(int $id): void
    {
        Cache::bump(self::VERSION);
        Cache::forget("bookings:item:$id", 'reports:bookings');
    }
}
