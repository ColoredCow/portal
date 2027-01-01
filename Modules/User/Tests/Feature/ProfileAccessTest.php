<?php

namespace Modules\User\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\User\Entities\User;
use Tests\TestCase;

class ProfileAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_edit_their_own_profile()
    {
        $this->signIn();

        $this->editProfile(auth()->user())->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('Asha Test', auth()->user()->fresh()->name);
    }

    public function test_people_cannot_edit_the_profile_of_a_colleague()
    {
        $colleague = User::factory()->create(['name' => 'Ravi Test']);
        $this->signIn();

        $this->editProfile($colleague)->assertForbidden();

        $this->assertSame('Ravi Test', $colleague->fresh()->name);
    }

    public function test_hr_edits_any_profile()
    {
        $colleague = User::factory()->create(['name' => 'Ravi Test']);
        $this->signInWithPermissions(['hr_employees.update']);

        $this->editProfile($colleague)->assertRedirect();

        $this->assertSame('Asha Test', $colleague->fresh()->name);
    }

    private function editProfile(User $user)
    {
        return $this->post("/user/profile/{$user->id}/edit", ['name' => 'Asha Test', 'nickName' => 'Asha']);
    }
}
