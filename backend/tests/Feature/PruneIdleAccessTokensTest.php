<?php

use App\Models\User;

it('deletes tokens that have been used or created more than a day ago', function () {
    $user = User::factory()->create();

    $staleUsed = $user->createToken('stale-used')->accessToken;
    $staleUsed->forceFill(['last_used_at' => now()->subDays(2)])->save();

    $staleUnused = $user->createToken('stale-unused')->accessToken;
    $staleUnused->forceFill(['last_used_at' => null, 'created_at' => now()->subDays(2)])->save();

    $recentUsed = $user->createToken('recent-used')->accessToken;
    $recentUsed->forceFill(['last_used_at' => now()->subHour()])->save();

    $recentUnused = $user->createToken('recent-unused')->accessToken;

    $this->artisan('auth:prune-idle-tokens')->assertSuccessful();

    $this->assertDatabaseMissing('personal_access_tokens', ['id' => $staleUsed->id]);
    $this->assertDatabaseMissing('personal_access_tokens', ['id' => $staleUnused->id]);
    $this->assertModelExists($recentUsed);
    $this->assertModelExists($recentUnused);
});
