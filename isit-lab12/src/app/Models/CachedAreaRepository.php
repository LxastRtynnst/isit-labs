<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Cache;

final class CachedAreaRepository extends AreaRepository
{
    public function all(): array
    {
        return Cache::remember('areas:all', 300, fn() => parent::all());
    }

    public function add(array $data): array
    {
        $area = parent::add($data);
        $this->invalidate();
        return $area;
    }

    public function update(int $id, array $data): ?array
    {
        $area = parent::update($id, $data);
        if ($area !== null) {
            $this->invalidate();
        }
        return $area;
    }

    public function delete(int $id): bool
    {
        $deleted = parent::delete($id);
        if ($deleted) {
            $this->invalidate();
        }
        return $deleted;
    }

    private function invalidate(): void
    {
        Cache::forget('areas:all', 'reports:bookings');
    }
}
