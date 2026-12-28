<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
 // ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/* Shared by the admin tests */

function boss(): App\Models\User
{
    $user = App\Models\User::factory()->create();
    $user->forceFill(['role_id' => App\Models\Role::where('is_super', true)->value('id'), 'role' => 'admin'])->save();

    return $user->fresh();
}

function member(array $permissions, array $scopes = []): App\Models\User
{
    static $n = 0;
    $role = App\Models\Role::create(['name' => 'Role '.++$n, 'permissions' => $permissions, 'scopes' => $scopes]);
    $user = App\Models\User::factory()->create();
    $user->forceFill(['role_id' => $role->id, 'role' => 'staff'])->save();

    return $user->fresh();
}

function invoiceFor(?App\Models\Project $project = null, array $over = []): App\Models\Document
{
    static $n = 0;

    return App\Models\Document::create($over + ['type' => 'invoice', 'number' => 'INV-T-'.++$n, 'client_name' => 'Acme', 'status' => 'pending', 'issue_date' => today(), 'currency' => 'PKR',
        'project_id' => $project?->id, 'data' => ['items' => [['name' => 'Site', 'qty' => 1, 'price' => 98765]], 'payment' => 'BANK-SECRET']]);
}

/** What a website form sends along when a person filled it in. */
function byHand(int $seconds = 30): array
{
    return ['form_time' => Illuminate\Support\Facades\Crypt::encryptString((string) (now()->timestamp - $seconds)), 'form_hand' => '1'];
}
