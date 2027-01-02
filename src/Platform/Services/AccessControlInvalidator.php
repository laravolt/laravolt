<?php

declare(strict_types=1);

namespace Laravolt\Platform\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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

    /**
     * Make every user load their permissions again. Nobody is signed out.
     */
    public function forgetCachedPermissions(): void
    {
        $user = app(config('laravolt.epicentrum.models.user'));
        $key = $user->getKeyName();

        $user->newQueryWithoutScopes()->toBase()->select($key)->chunkById(1000, function ($users) use ($key): void {
            foreach ($users as $row) {
                Cache::forget("users.{$row->{$key}}.permissions");
            }
        }, $key);
    }

    protected function deleteDatabaseSessions(mixed $userId): void
    {
        // When the role is saved. Inside its transaction, a query that fails would
        // stop (PostgreSQL) or silently undo (SQL Server) the change of the role.
        // afterCommit() waits for the last transaction of any connection, so look
        // for the one of the role.
        $delete = fn () => $this->deleteDatabaseSessionsNow($userId);

        try {
            $connection = app(config('laravolt.epicentrum.models.role'))->getConnection()->getName();
            $transaction = app('db.transactions')->callbackApplicableTransactions()
                ->last(fn ($transaction) => $transaction->connection === $connection);
        } catch (Throwable $e) {
            Log::warning('The sessions of users whose access changed could not be deleted.', ['exception' => $e]);

            return;
        }

        $transaction === null ? $delete() : $transaction->addCallback($delete);
    }

    private function deleteDatabaseSessionsNow(mixed $userId): void
    {
        try {
            $connection = config('session.connection');
            $table = config('session.table', 'sessions');
            $schema = Schema::connection($connection);

            if (! $schema->hasTable($table) || ! $schema->hasColumn($table, 'user_id')) {
                return;
            }

            DB::connection($connection)->table($table)->where('user_id', $userId)->delete();
        } catch (Throwable) {
            // Session invalidation is best-effort because Laravolt can run with
            // non-database session drivers or applications without session table.
        }
    }
}
