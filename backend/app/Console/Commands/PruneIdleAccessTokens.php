<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Laravel\Sanctum\PersonalAccessToken;

class PruneIdleAccessTokens extends Command
{
    protected $signature = 'auth:prune-idle-tokens';

    protected $description = 'Delete personal access tokens that have been idle for over a day';

    public function handle(): int
    {
        PersonalAccessToken::query()
            ->where(fn ($query) => $query
                ->where('last_used_at', '<', now()->subDay())
                ->orWhere(fn ($query) => $query->whereNull('last_used_at')->where('created_at', '<', now()->subDay())))
            ->delete();

        return self::SUCCESS;
    }
}
