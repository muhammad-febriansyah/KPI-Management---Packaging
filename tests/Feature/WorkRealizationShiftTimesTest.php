<?php

use App\Models\Client;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkRealization;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function shiftTimesLeader(Client $client): User
{
    $role = Role::query()->firstOrCreate(['code' => 'leader'], ['name' => 'Leader']);
    $role->permissions()->syncWithoutDetaching([Permission::query()->firstOrCreate(['code' => 'menu.realizations'], ['name' => 'Menu: Realisasi'])->getKey()]);
    $user = User::factory()->create();
    $user->clients()->attach($client, ['role_id' => $role->getKey(), 'is_default' => true, 'status' => 'active']);

    return $user;
}

it('returns the master shift hours with the shift options', function () {
    $client = Client::factory()->create();
    $shift = Shift::factory()->create(['client_id' => $client->getKey(), 'name' => 'Shift Malam', 'start_time' => '22:30', 'end_time' => '06:30']);

    $this->actingAs(shiftTimesLeader($client))->withSession(['current_client_id' => $client->getKey()])
        ->getJson(route('shifts.options'))
        ->assertOk()
        ->assertExactJson(['results' => [['id' => $shift->getKey(), 'text' => 'Shift Malam', 'start_time' => '22:30', 'end_time' => '06:30']]]);
});

it('keeps saved hours on the edit page and carries the shift hours for re-selecting it', function () {
    $client = Client::factory()->create();
    $admin = User::factory()->superAdmin()->create();
    $shift = Shift::factory()->create(['client_id' => $client->getKey(), 'start_time' => '07:00', 'end_time' => '15:00']);
    $product = Product::factory()->create(['client_id' => $client->getKey()]);
    $realization = WorkRealization::query()->withoutGlobalScopes()->create([
        'client_id' => $client->getKey(), 'work_date' => '2026-09-09', 'shift_id' => $shift->getKey(), 'product_id' => $product->getKey(),
        'sku_snapshot' => $product->sku, 'product_name_snapshot' => $product->name, 'unit_name_snapshot' => 'Box',
        'total_output' => 10, 'start_time' => '08:15', 'end_time' => '16:45', 'created_by' => $admin->getKey(),
    ]);

    $this->actingAs($admin)->withSession(['current_client_id' => $client->getKey()])
        ->get(route('realizations.edit', $realization))
        ->assertOk()
        ->assertSee('data-shift-start="07:00" data-shift-end="15:00" selected', false)
        ->assertSee('name="start_time" value="08:15"', false)
        ->assertSee('name="end_time" value="16:45"', false);
});
