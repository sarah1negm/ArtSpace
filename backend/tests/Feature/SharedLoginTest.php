<?php

namespace Tests\Feature;

use App\Models\ArtworkSale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SharedLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_can_create_an_account_with_a_server_assigned_role(): void
    {
        $this->artisan('artspace:create-user', [
            'username' => 'artspace_admin',
            'email' => 'admin@example.test',
            'role' => 'admin',
        ])->expectsQuestion('Password', 'SecurePassword123')
            ->expectsQuestion('Confirm password', 'SecurePassword123')
            ->assertExitCode(0);

        $user = User::where('username', 'artspace_admin')->firstOrFail();
        $this->assertSame('admin', $user->role);
        $this->assertTrue(Hash::check('SecurePassword123', $user->password));
    }

    public function test_accounts_use_the_same_session_contract_with_server_owned_roles(): void
    {
        foreach (['student', 'accountant', 'admin'] as $role) {
            $user = User::factory()->create(['username' => $role, 'role' => $role]);
            $this->postJson('/api/auth/session', ['identifier' => $user->email, 'password' => 'password'])
                ->assertOk()->assertJsonPath('user.role', $role)->assertJsonMissingPath('user.password');
            $this->getJson('/api/auth/session')->assertJsonPath('user.id', (string) $user->id);
            $this->getJson('/api/student/dashboard')->assertStatus($role === 'student' ? 200 : 403);
            $this->deleteJson('/api/auth/session')->assertNoContent();
            $this->getJson('/api/auth/session')->assertExactJson(['user' => null]);
            $this->getJson('/api/student/dashboard')->assertUnauthorized();
        }
    }

    public function test_profile_can_be_read_and_deleted_only_with_password_and_without_financial_history(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        $this->actingAs($user)->getJson('/api/auth/profile')
            ->assertOk()->assertJsonPath('user.id', (string) $user->id);

        $this->deleteJson('/api/auth/profile', ['password' => 'wrong-password'])->assertUnprocessable();
        $this->assertDatabaseHas('users', ['id' => $user->id]);

        ArtworkSale::create([
            'user_id' => $user->id, 'artwork_title' => 'Recorded work',
            'price_minor' => 10000, 'sold_on' => '2026-12-01',
        ]);
        $this->deleteJson('/api/auth/profile', ['password' => 'password'])
            ->assertStatus(409);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_profile_deletion_invalidates_the_session_when_no_financial_records_exist(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        $this->actingAs($user)->deleteJson('/api/auth/profile', ['password' => 'password'])
            ->assertNoContent();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->getJson('/api/auth/session')->assertExactJson(['user' => null]);
    }

    public function test_profile_deletion_requires_authentication_and_preserves_the_last_administrator(): void
    {
        $this->deleteJson('/api/auth/profile', ['password' => 'password'])->assertUnauthorized();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->deleteJson('/api/auth/profile', ['password' => 'password'])
            ->assertStatus(409)->assertJsonPath('message', 'The last administrator account cannot be deleted.');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_registration_and_profile_updates_cannot_choose_a_privileged_role(): void
    {
        $profile = [
            'name' => 'Test Student',
            'email' => 'Student@example.test',
            'preferences' => ['theme' => 'dark', 'newsletter' => true],
            'role' => 'admin',
        ];
        $this->postJson('/api/auth/register', $profile + [
            'username' => 'TestStudent',
            'password' => 'StudentPass17',
            'cardLast4' => '0007',
        ])->assertCreated();

        $user = User::where('username', 'teststudent')->firstOrFail();
        $this->assertTrue(Hash::check('StudentPass17', $user->password));
        $this->assertGuest();
        $this->postJson('/api/auth/session', ['identifier' => 'teststudent', 'password' => 'wrong'])
            ->assertUnauthorized();
        $this->postJson('/api/auth/session', ['identifier' => 'TESTSTUDENT', 'password' => 'StudentPass17'])
            ->assertOk()->assertJsonPath('user.role', 'student')->assertJsonPath('user.cardLast4', '0007');
        $profile['name'] = 'Updated Name';
        $this->patchJson('/api/auth/profile', $profile)->assertOk()
            ->assertJsonPath('user.name', 'Updated Name')->assertJsonPath('user.role', 'student');
    }
}
