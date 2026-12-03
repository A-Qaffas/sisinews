<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Media;
use App\Models\User;

/**
 * The picture library. Whoever writes stories may search it, reuse its pictures and add new ones, and fix the
 * caption and keywords of a picture they uploaded; `media.manage` edits any picture and hides or shows it again.
 * Nothing here deletes a file: hiding (delete) only takes the picture out of the library, stories keep showing it.
 */
class MediaPolicy
{
    public function before(User $user): ?bool
    {
        return $user->is_active ? null : false;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::WriteStories) || $user->hasPermission(Permission::ManageMedia);
    }

    public function view(User $user, Media $media): bool
    {
        return $this->viewAny($user) && (! $media->isHidden() || $user->hasPermission(Permission::ManageMedia));
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Media $media): bool
    {
        if ($user->hasPermission(Permission::ManageMedia)) {
            return true;
        }

        return $user->hasPermission(Permission::WriteStories)
            && ! $media->isHidden()
            && $media->uploaded_by !== null
            && (int) $media->uploaded_by === (int) $user->getKey();
    }

    /** Hide from the library (the file and the stories using it are untouched). */
    public function delete(User $user, Media $media): bool
    {
        return $user->hasPermission(Permission::ManageMedia);
    }

    public function restore(User $user, Media $media): bool
    {
        return $user->hasPermission(Permission::ManageMedia);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Media $media): bool
    {
        return false;
    }
}
