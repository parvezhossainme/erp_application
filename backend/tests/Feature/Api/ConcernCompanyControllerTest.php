<?php

use App\Models\ConcernCompany;

it('creates and updates a concern company with multiple signers', function () {
    $actor = adminUser();

    $create = $this->actingAs($actor, 'sanctum')
        ->postJson('/api/concern-companies', [
            'name' => 'Acme Engineering',
            'signature_by' => ['MD. Ehsanul Haque Dewan', 'MD. Sohel Rana'],
        ])
        ->assertStatus(201)
        ->assertJsonPath('data.signature_by', ['MD. Ehsanul Haque Dewan', 'MD. Sohel Rana']);

    $id = $create->json('data.id');

    $this->actingAs($actor, 'sanctum')
        ->putJson("/api/concern-companies/{$id}", [
            'signature_by' => ['  MD. Sohel Rana  ', '', 'E. H Nahid'],
        ])
        ->assertOk()
        ->assertJsonPath('data.signature_by', ['MD. Sohel Rana', 'E. H Nahid']);

    expect(ConcernCompany::find($id)->signature_by)->toBe(['MD. Sohel Rana', 'E. H Nahid']);

    $this->actingAs($actor, 'sanctum')
        ->getJson('/api/concern-companies?active=1')
        ->assertOk()
        ->assertJsonPath('data.concern_companies.0.signature_by', ['MD. Sohel Rana', 'E. H Nahid']);
});
