<?php

use Illuminate\Support\Facades\DB;

it('connects to the dedicated PostgreSQL test database', function () {
    expect(DB::connection()->getPdo())->not->toBeNull();

    expect(DB::connection()->getDatabaseName())
        ->toBe('kasbify_test');
});
