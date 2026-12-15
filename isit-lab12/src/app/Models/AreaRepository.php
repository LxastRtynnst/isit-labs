<?php
// app/Models/AreaRepository.php — модель площадок (таблица areas).

declare(strict_types=1);

namespace App\Models;

class AreaRepository extends PgRepository
{
    protected string $table = 'areas';
    protected string $columns = 'id, name, description, area_type';
}