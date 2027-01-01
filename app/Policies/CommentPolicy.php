<?php

namespace App\Policies;

use App\Models\Comment;
use Illuminate\Auth\Access\HandlesAuthorization;
use Modules\User\Entities\User;

class CommentPolicy
{
    use HandlesAuthorization;

    public function update(User $user, Comment $comment)
    {
        return $user->id == $comment->user_id;
    }

    public function delete(User $user, Comment $comment)
    {
        return $user->id == $comment->user_id;
    }
}
