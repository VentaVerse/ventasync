<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Admin\Permission;
use App\Models\Admin\UserGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AppPasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('permissions:sync-catalog');
        $this->user = $this->person('mara', true);
        $this->token = $this->signIn('mara', 'old-secret-1');
    }

    private function person(string $username, bool $mayChange): User
    {
        $group = UserGroup::create(['name' => 'Group of ' . $username]);
        if ($mayChange) {
            $group->permissions()->attach(Permission::where('key', 'manage_account/password')->pluck('id')->all());
        }

        return User::factory()->create(['username' => $username, 'password' => Hash::make('old-secret-1'), 'user_group_id' => $group->id]);
    }

    private function signIn(string $username, string $password): string
    {
        return (string) $this->postJson('/api/app/v1/login', ['username' => $username, 'password' => $password])->assertOk()->json('token');
    }

    private function phone(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json']);
    }

    private function change(string $token, array $over = []): \Illuminate\Testing\TestResponse
    {
        return $this->phone($token)->putJson('/api/app/v1/password', $over + [
            'current_password' => 'old-secret-1', 'password' => 'new-secret-2', 'password_confirmation' => 'new-secret-2',
        ]);
    }

    public function test_the_right_current_password_sets_a_new_one_and_keeps_this_phone_signed_in(): void
    {
        $other = $this->user->createToken('another-device')->plainTextToken;

        $fresh = (string) $this->change($this->token)->assertOk()->assertJsonPath('message', 'Password changed.')->json('token');

        $this->assertTrue(Hash::check('new-secret-2', $this->user->fresh()->password));
        $this->assertSame(1, $this->user->tokens()->count());
        $this->phone($fresh)->getJson('/api/app/v1/user')->assertOk();
        $this->phone($this->token)->getJson('/api/app/v1/user')->assertUnauthorized();
        $this->phone($other)->getJson('/api/app/v1/user')->assertUnauthorized();

        $entry = ActivityLog::where('action', 'password_changed')->sole();
        $this->assertSame($this->user->id, (int) $entry->subject_id);
        $this->assertStringNotContainsString('secret', json_encode($entry->toArray()));
    }

    public function test_a_wrong_current_password_changes_nothing(): void
    {
        $this->change($this->token, ['current_password' => 'not-it'])->assertStatus(422)->assertJsonValidationErrors('current_password');

        $this->assertTrue(Hash::check('old-secret-1', $this->user->fresh()->password));
        $this->phone($this->token)->getJson('/api/app/v1/user')->assertOk();
    }

    public function test_the_new_password_follows_the_rules_and_must_be_typed_twice(): void
    {
        $this->change($this->token, ['password' => 'short', 'password_confirmation' => 'short'])->assertStatus(422)->assertJsonValidationErrors('password');
        $this->change($this->token, ['password_confirmation' => 'something-else'])->assertStatus(422)->assertJsonValidationErrors('password');

        $this->assertTrue(Hash::check('old-secret-1', $this->user->fresh()->password));
    }

    public function test_a_group_without_change_own_password_is_refused(): void
    {
        $demo = $this->person('demo', false);

        $this->change($this->signIn('demo', 'old-secret-1'))->assertForbidden();

        $this->assertTrue(Hash::check('old-secret-1', $demo->fresh()->password));
    }

    public function test_it_changes_only_the_signed_in_account(): void
    {
        $bystander = $this->person('ben', true);

        $this->change($this->token, ['user_id' => $bystander->id, 'username' => 'ben'])->assertOk();

        $this->assertTrue(Hash::check('old-secret-1', $bystander->fresh()->password));
    }

    public function test_nobody_signed_in_is_turned_away_and_the_old_address_has_no_such_call(): void
    {
        $this->putJson('/api/app/v1/password', [])->assertUnauthorized();
        $this->change($this->token)->assertOk();
        $this->phone($this->signIn('mara', 'new-secret-2'))->putJson('/api/password', [])->assertNotFound();
    }

    public function test_repeated_tries_are_slowed_down(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->change($this->token, ['current_password' => 'guess-' . $i])->assertStatus(422);
        }

        $this->change($this->token, ['current_password' => 'guess-6'])->assertStatus(429);
    }
}
