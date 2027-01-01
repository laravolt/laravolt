<?php

declare(strict_types=1);

namespace Laravolt\Platform\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AccessControlInvalidator
{
    public function invalidateUser(Model $user): void
    {
        $userId = $user->getKey();

        Cache::forget("users.{$userId}.permissions");
        $this->deleteDatabaseSessions($userId);
    }

    public function invalidateUsers(iterable $users): void
    {
        $userIds = [];

        foreach ($users as $user) {
            if ($user instanceof Model) {
                $userIds[] = $user->getKey();
                Cache::forget("users.{$user->getKey()}.permissions");
            }
        }

        // After the loop: $users can be a cursor that is still being read.
        foreach ($userIds as $userId) {
            $this->deleteDatabaseSessions($userId);
        }
    }

    protected function deleteDatabaseSessions(mixed $userId): void
    {
        try {
            $connection = config('session.connection');
            $table = config('session.table', 'sessions');
            $schema = Schema::connection($connection);

            if (! $schema->hasTable($table) || ! $schema->hasColumn($table, 'user_id')) {
                return;
            }

            // Its own transaction (a savepoint inside another one): on PostgreSQL a
            // failed query would otherwise stop the work of the caller as well.
            $sessions = DB::connection($connection);
            $sessions->transaction(fn () => $sessions->table($table)->where('user_id', $userId)->delete());
        } catch (Throwable) {
            // Session invalidation is best-effort because Laravolt can run with
            // non-database session drivers or applications without session table.
        }
    }
}
