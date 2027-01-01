<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\KnowledgeCafe\Library\Book;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\User\Entities\User;
use Tests\TestCase;

class CommentAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_change_and_delete_their_own_comments()
    {
        $this->signIn();
        $comment = $this->commentOf(auth()->user());

        $this->putJson("/comments/{$comment->id}", ['comment' => 'Edited'])->assertOk();
        $this->assertSame('Edited', $comment->fresh()->body);

        $this->deleteJson("/comments/{$comment->id}")->assertOk();
        $this->assertNull($comment->fresh());
    }

    public function test_people_cannot_change_or_delete_the_comments_of_a_colleague()
    {
        $comment = $this->commentOf(User::factory()->create());
        $this->signIn();

        $this->putJson("/comments/{$comment->id}", ['comment' => 'Edited'])->assertForbidden();
        $this->deleteJson("/comments/{$comment->id}")->assertForbidden();

        $this->assertSame('Good book', $comment->fresh()->body);
    }

    private function commentOf(User $user): Comment
    {
        return Comment::create([
            'user_id' => $user->id,
            'body' => 'Good book',
            'commentable_id' => 1,
            'commentable_type' => Book::class,
        ]);
    }
}
