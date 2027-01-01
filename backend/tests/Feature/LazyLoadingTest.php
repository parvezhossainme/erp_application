<?php

use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('prevents lazy loading outside production', function () {
    expect(Model::preventsLazyLoading())->toBeTrue();
});

it('loads the user list with roles and permissions in a fixed number of queries', function () {
    $role = Role::create(['name' => 'Cashier', 'guard_name' => 'web']);
    $role->givePermissionTo(Permission::findOrCreate('sales.view', 'web'));
    User::factory()->count(2)->create()->each(fn (User $user) => $user->assignRole($role));

    $countQueries = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $users = app(UserService::class)->paginate(15);
        UserResource::collection($users)->resolve();

        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    $withTwoUsers = $countQueries();

    User::factory()->count(4)->create()->each(fn (User $user) => $user->assignRole($role));

    expect($countQueries())->toBe($withTwoUsers);
});
