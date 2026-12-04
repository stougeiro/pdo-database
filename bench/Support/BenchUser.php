<?php declare(strict_types=1);

namespace Bench\Support;

use STDW\Pdo\Model\ModelAbstracted;

final class BenchUser extends ModelAbstracted
{
    protected string $table = 'users';
}
