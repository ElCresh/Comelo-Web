<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Household;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UsersPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($this->admin);
    }

    public function test_non_admin_gets_404_on_the_page(): void
    {
        auth()->logout();

        $this->actingAs(User::factory()->create())->get('/admin/users')->assertNotFound();
    }

    public function test_admin_opens_the_list_with_the_columns(): void
    {
        $this->get('/admin/users')->assertOk();

        Livewire::test(ListUsers::class)
            ->assertCanRenderTableColumn('name')
            ->assertCanRenderTableColumn('email')
            ->assertCanRenderTableColumn('email_verified')
            ->assertCanRenderTableColumn('two_factor')
            ->assertCanRenderTableColumn('is_admin')
            ->assertCanRenderTableColumn('households_count')
            ->assertCanRenderTableColumn('created_at');
    }

    public function test_columns_show_the_state_of_each_user(): void
    {
        $verified = User::factory()->withTwoFactor()->create();
        $plain = User::factory()->unverified()->create();
        $household = Household::factory()->create();
        $household->members()->attach($verified, ['joined_at' => now()]);

        Livewire::test(ListUsers::class)
            ->assertTableColumnStateSet('households_count', 1, $verified)
            ->assertTableColumnStateSet('households_count', 0, $plain)
            ->assertTableColumnStateSet('email_verified', true, $verified)
            ->assertTableColumnStateSet('email_verified', false, $plain)
            ->assertTableColumnStateSet('two_factor', true, $verified)
            ->assertTableColumnStateSet('two_factor', false, $plain)
            ->assertTableColumnStateSet('is_admin', true, $this->admin)
            ->assertTableColumnStateSet('is_admin', false, $plain);
    }

    public function test_search_by_name_and_email(): void
    {
        $anna = User::factory()->create(['name' => 'Anna Rossi', 'email' => 'anna@example.test']);
        $bruno = User::factory()->create(['name' => 'Bruno Verdi', 'email' => 'bruno@example.test']);

        Livewire::test(ListUsers::class)
            ->searchTable('Anna')
            ->assertCanSeeTableRecords([$anna])
            ->assertCanNotSeeTableRecords([$bruno])
            ->searchTable('bruno@example')
            ->assertCanSeeTableRecords([$bruno])
            ->assertCanNotSeeTableRecords([$anna]);
    }

    public function test_filter_administrators(): void
    {
        $other = User::factory()->create();

        Livewire::test(ListUsers::class)
            ->filterTable('administrators')
            ->assertCanSeeTableRecords([$this->admin])
            ->assertCanNotSeeTableRecords([$other]);
    }

    public function test_administrators_pill_shows_the_count(): void
    {
        User::factory()->count(2)->create(['is_admin' => true]);
        User::factory()->create();

        $this->get('/admin/users')
            ->assertOk()
            ->assertSeeInOrder(['Administrators', '<small class="admin-count">3</small>'], false);
    }

    public function test_make_admin(): void
    {
        $other = User::factory()->create();

        Livewire::test(ListUsers::class)
            ->assertActionVisible(TestAction::make('makeAdmin')->table($other))
            ->assertActionHidden(TestAction::make('removeAdmin')->table($other))
            ->callAction(TestAction::make('makeAdmin')->table($other));

        $this->assertTrue($other->fresh()->is_admin);
    }

    public function test_remove_admin(): void
    {
        $other = User::factory()->create(['is_admin' => true]);

        Livewire::test(ListUsers::class)
            ->assertActionVisible(TestAction::make('removeAdmin')->table($other))
            ->assertActionHidden(TestAction::make('makeAdmin')->table($other))
            ->callAction(TestAction::make('removeAdmin')->table($other));

        $this->assertFalse($other->fresh()->is_admin);
    }

    public function test_cannot_remove_own_role(): void
    {
        User::factory()->create(['is_admin' => true]);

        Livewire::test(ListUsers::class)
            ->assertActionHidden(TestAction::make('removeAdmin')->table($this->admin));
    }

    public function test_last_admin_message(): void
    {
        $last = User::factory()->create(['is_admin' => true]);
        // The acting administrator is demoted behind the page's back, so the target is the last one.
        $this->admin->forceFill(['is_admin' => false])->save();

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('removeAdmin')->table($last))
            ->assertNotified(__('The last administrator cannot be removed.'));

        $this->assertTrue($last->fresh()->is_admin);
    }

    public function test_no_create_edit_or_delete(): void
    {
        $other = User::factory()->create();

        $this->get('/admin/users/create')->assertNotFound();
        $this->get("/admin/users/{$other->id}/edit")->assertNotFound();

        Livewire::test(ListUsers::class)
            ->assertActionDoesNotExist(TestAction::make('delete')->table($other))
            ->assertActionDoesNotExist(TestAction::make('edit')->table($other));
    }

    public function test_delete_a_user_with_their_lone_household(): void
    {
        $other = User::factory()->create();
        $household = Household::factory()->create();
        $household->members()->attach($other, ['joined_at' => now(), 'role' => 'owner']);
        $other->createToken('phone');

        Livewire::test(ListUsers::class)
            ->assertActionVisible(TestAction::make('deleteUser')->table($other))
            ->callAction(TestAction::make('deleteUser')->table($other))
            ->assertNotified(__('Account deleted.'));

        $this->assertModelMissing($other);
        $this->assertSoftDeleted($household);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $other->id]);
    }

    public function test_administrators_cannot_be_deleted_from_the_list(): void
    {
        $other = User::factory()->create(['is_admin' => true]);

        Livewire::test(ListUsers::class)
            ->assertActionHidden(TestAction::make('deleteUser')->table($other))
            ->assertActionHidden(TestAction::make('deleteUser')->table($this->admin));
    }

    public function test_no_private_data_in_the_page(): void
    {
        $user = User::factory()->withTwoFactor()->create(['timezone' => 'Pacific/Kiritimati']);
        $household = Household::factory()->create(['name' => 'Casa Segreta']);
        $household->members()->attach($user, ['joined_at' => now()]);

        $html = Livewire::test(ListUsers::class)->html();

        $this->assertStringNotContainsString('Pacific/Kiritimati', $html);
        $this->assertStringNotContainsString('Casa Segreta', $html);
        $this->assertStringNotContainsString('recovery-code-1', $html);
    }
}
