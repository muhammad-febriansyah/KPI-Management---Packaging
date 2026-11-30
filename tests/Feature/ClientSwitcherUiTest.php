<?php

use App\Models\Client;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A role that may open the product pages, which is where these tests read the header from.
 */
function switcherTestRole(): Role
{
    $role = Role::factory()->create();
    $role->permissions()->attach(Permission::query()->firstOrCreate(['code' => 'menu.products'], ['name' => 'Menu: Produk']));

    return $role;
}

it('does not show a global client switcher to a super admin with multiple clients', function () {
    $user = User::factory()->superAdmin()->create();
    $active = Client::factory()->create(['name' => 'PT Satu']);
    $other = Client::factory()->create(['name' => 'PT Dua']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $active->getKey()])
        ->get(route('products.index'));

    $response->assertOk()
        ->assertDontSee('data-client-switcher', false)
        ->assertSee('data-product-client-filter', false)
        ->assertSee('value="'.$other->getKey().'">'.$other->code.' — '.$other->name.'</option>', false);
});

it('hides the switcher when the user reaches only one client', function () {
    $user = User::factory()->create();
    $client = Client::factory()->create();
    $user->clients()->attach($client, ['role_id' => switcherTestRole()->getKey(), 'status' => 'active']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $client->getKey()])
        ->get(route('products.index'));

    $response->assertOk()->assertDontSee('data-client-switcher', false);
});

it('names no other client to a user assigned to several', function () {
    $user = User::factory()->create();
    $reachable = Client::factory()->create(['name' => 'PT Terjangkau']);
    $alsoReachable = Client::factory()->create(['name' => 'PT Juga Terjangkau']);
    $otherClient = Client::factory()->create(['name' => 'PT Terlarang']);
    $user->clients()->attach($reachable, ['role_id' => switcherTestRole()->getKey(), 'status' => 'active']);
    $user->clients()->attach($alsoReachable, ['role_id' => switcherTestRole()->getKey(), 'status' => 'active']);

    $response = $this->actingAs($user)
        ->withSession(['current_client_id' => $reachable->getKey()])
        ->get(route('products.index'));

    $response->assertOk()
        ->assertDontSee('data-client-switcher', false)
        ->assertDontSee($alsoReachable->name)
        ->assertDontSee($otherClient->name);
});
