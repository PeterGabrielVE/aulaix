<?php

declare(strict_types=1);

namespace Tests\Fixtures\Attendance;

use AulaX\Shared\Application\TransactionManager;

final class InlineTransactions implements TransactionManager
{
    public function run(callable $callback): mixed
    {
        return $callback();
    }
}
