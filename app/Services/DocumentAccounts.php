<?php

namespace App\Services;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DocumentAccounts
{
    /** @param array{name: string, email: string, password: string} $attributes */
    public function register(array $attributes): User
    {
        return $this->synchronized(function () use ($attributes): User {
            $role = User::query()->exists() ? null : 'admin';
            $user = new User($attributes);
            $user->forceFill(['document_role' => $role])->save();

            return $user;
        });
    }

    public function changeRole(User $target, ?string $role, ?User $administrator = null): void
    {
        $this->synchronized(function () use ($target, $role, $administrator): void {
            if ($administrator !== null) {
                abort_unless(DocumentAccess::role($administrator->refresh()) === 'admin', 403);
                if ($administrator->is($target)) {
                    throw ValidationException::withMessages(['role' => 'Ask another administrator to change your role.']);
                }
            }

            $target->refresh();
            if ($role !== 'admin') {
                $this->protectLastAdmin($target, 'role');
            }
            $target->forceFill(['document_role' => $role]);
            if ($role === null) {
                $target->forceFill(['dav_secret_hash' => null]);
                DB::table('document_permissions')->where('user_id', $target->id)->delete();
            }
            $target->save();
        });
    }

    public function delete(User $user): void
    {
        $this->synchronized(function () use ($user): void {
            $user->refresh();
            $this->protectLastAdmin($user, 'password');
            $user->delete();
        });
    }

    public function setKey(User $user, bool $issue, ?User $administrator = null): ?string
    {
        return $this->synchronized(function () use ($user, $issue, $administrator): ?string {
            if ($administrator !== null) {
                abort_unless(DocumentAccess::role($administrator->refresh()) === 'admin', 403);
            }
            $user->refresh();
            if (DocumentAccess::role($user) === null) {
                throw ValidationException::withMessages(['key' => 'Assign a document role first.']);
            }

            $key = $issue ? bin2hex(random_bytes(24)) : null;
            $user->forceFill(['dav_secret_hash' => $key === null ? null : hash('sha256', $key)])->save();

            return $key;
        });
    }

    private function protectLastAdmin(User $user, string $field): void
    {
        if (DocumentAccess::role($user) === 'admin'
            && ! User::query()->where('document_role', 'admin')->whereKeyNot($user->id)->exists()) {
            throw ValidationException::withMessages([$field => 'At least one document administrator must remain.']);
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    private function synchronized(Closure $operation): mixed
    {
        return DB::transaction(function () use ($operation): mixed {
            // Take the write lock before any account read, including on SQLite.
            DB::table('document_account_guard')->where('id', 1)->increment('revision');

            return $operation();
        }, 3);
    }
}
