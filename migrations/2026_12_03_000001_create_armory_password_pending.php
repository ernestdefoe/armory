<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

// Members who signed up through Battle.net and have never chosen a password
// (core gives them a random one they can't know). Backfilled from the
// battlenet login providers that exist before this release.
return [
    'up' => function (Builder $schema) {
        if (! $schema->hasTable('armory_password_pending')) {
            $schema->create('armory_password_pending', function (Blueprint $table) {
                $table->unsignedInteger('user_id')->primary();
                $table->dateTime('created_at')->nullable();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        $db = $schema->getConnection();
        $now = date('Y-m-d H:i:s');
        $db->table('login_providers')->where('provider', 'battlenet')->distinct()->orderBy('user_id')
            ->pluck('user_id')
            ->chunk(500)
            ->each(fn ($ids) => $db->table('armory_password_pending')->insertOrIgnore(
                $ids->map(fn ($id) => ['user_id' => (int) $id, 'created_at' => $now])->all()
            ));
    },
    'down' => function (Builder $schema) {
        $schema->dropIfExists('armory_password_pending');
    },
];
