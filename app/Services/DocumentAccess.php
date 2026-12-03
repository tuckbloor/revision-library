<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

class DocumentAccess
{
    public const ROLES = ['admin', 'editor', 'viewer'];

    public static function role(User $user): ?string
    {
        $role = $user->getAttribute('document_role');

        return in_array($role, self::ROLES, true) ? $role : null;
    }

    public static function visible(User $user): Builder
    {
        $query = DB::table('documents')->where('temporary', false);
        $role = self::role($user);
        if ($role === 'admin') {
            return $query;
        }
        if ($role === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $query) use ($user): void {
            $query->where(function (Builder $shared) use ($user): void {
                $shared->where('restricted', false)->whereNotExists(fn (Builder $grant) => self::grants($grant, $user)->where('level', 'none'));
            })->orWhereExists(fn (Builder $grant) => self::grants($grant, $user)->whereIn('level', ['read', 'edit']));
        });
    }

    public static function level(User $user, stdClass $document): string
    {
        $role = self::role($user);
        if ($role === null) {
            return 'none';
        }
        if ($document->temporary) {
            return (int) $document->owner_id === $user->id ? 'edit' : 'none';
        }
        if ($role === 'admin') {
            return 'edit';
        }

        $grant = DB::table('document_permissions')->where('document_id', $document->id)->where('user_id', $user->id)->value('level');

        return $grant ?? ($document->restricted ? 'none' : ($role === 'editor' ? 'edit' : 'read'));
    }

    public static function canCreate(User $user, bool $temporary): bool
    {
        return in_array(self::role($user), ['admin', 'editor'], true)
            || ($temporary && self::role($user) === 'viewer'
                && DB::table('document_permissions')->where('user_id', $user->id)->where('level', 'edit')->exists());
    }

    private static function grants(Builder $query, User $user): Builder
    {
        return $query->from('document_permissions')->whereColumn('document_id', 'documents.id')->where('user_id', $user->id);
    }
}
