<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PnpRegions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    private function profileData(array $overrides = []): array
    {
        return [
            'first_name' => 'Test',
            'last_name' => 'User',
            'rank' => 'Police Captain (PCpt)',
            'unit_office' => 'Station 5',
            'region' => PnpRegions::all()[0],
            ...$overrides,
        ];
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch('/profile', $this->profileData())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test', $user->first_name);
        $this->assertSame('User', $user->last_name);
        $this->assertSame('Police Captain (PCpt)', $user->rank);
        $this->assertSame('Station 5', $user->unit_office);
    }

    public function test_email_cannot_be_changed_from_the_profile(): void
    {
        $user = User::factory()->create();
        $email = $user->email;

        $this->actingAs($user)->patch('/profile', $this->profileData(['email' => 'other@example.com']))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();
        $this->assertSame($email, $user->email, 'The email is the sign-in identity and is ignored.');
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertSoftDeleted($user);
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
