<?php

use App\Models\Store;
use App\Models\StoreMembership;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

function createStoreExportContextForA20(): array
{
    $manager = User::factory()->create(['name' => 'CSV Manager']);
    $assignee = User::factory()->create(['name' => 'CSV Assignee']);
    $store = Store::factory()->create();

    StoreMembership::create([
        'store_id' => $store->id,
        'user_id' => $manager->id,
        'role' => 'manager',
    ]);

    StoreMembership::create([
        'store_id' => $store->id,
        'user_id' => $assignee->id,
        'role' => 'staff',
    ]);

    return [$manager, $assignee, $store];
}

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-29 12:00:00'));
});

it('exports store tasks as a csv download with the expected headers and rows', function () {
    [$manager, $assignee, $store] = createStoreExportContextForA20();

    $task = Task::forceCreate([
        'store_id' => $store->id,
        'created_by' => $manager->id,
        'assigned_to' => $assignee->id,
        'title' => '=SUM(A1:A2)',
        'description' => 'Review, validate, and export',
        'status' => 'todo',
        'priority' => 'high',
        'due_at' => '2026-12-01 10:00:00',
        'completed_at' => null,
    ]);

    Sanctum::actingAs($manager);

    $response = $this->get("/api/v1/stores/{$store->id}/tasks/export");

    $response->assertOk()
        ->assertDownload('kasbify-tasks-2026-11-29.csv')
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    $csv = str_replace("\xEF\xBB\xBF", '', $response->streamedContent());
    $lines = preg_split('/\r\n|\n|\r/', trim($csv));
    $rows = array_map(fn (string $line) => str_getcsv($line), $lines);

    expect($rows[0])->toBe([
        'id',
        'title',
        'description',
        'status',
        'priority',
        'creator_name',
        'assignee_name',
        'due_at',
        'completed_at',
        'created_at',
    ]);

    expect($rows)->toHaveCount(2);
    expect($rows[1][0])->toBe((string) $task->id);
    expect($rows[1][1])->toBe("'=SUM(A1:A2)");
    expect($rows[1][2])->toBe('Review, validate, and export');
    expect($rows[1][3])->toBe('todo');
    expect($rows[1][4])->toBe('high');
    expect($rows[1][5])->toBe('CSV Manager');
    expect($rows[1][6])->toBe('CSV Assignee');
});

it('applies export filters and excludes tasks invisible to staff', function () {
    [$manager, $assignee, $store] = createStoreExportContextForA20();

    Task::forceCreate([
        'store_id' => $store->id,
        'created_by' => $manager->id,
        'assigned_to' => $assignee->id,
        'title' => 'Visible assigned task',
        'description' => null,
        'status' => 'todo',
        'priority' => 'high',
    ]);

    Task::forceCreate([
        'store_id' => $store->id,
        'created_by' => $manager->id,
        'assigned_to' => null,
        'title' => 'Invisible unassigned task',
        'description' => null,
        'status' => 'todo',
        'priority' => 'high',
    ]);

    Task::forceCreate([
        'store_id' => $store->id,
        'created_by' => $manager->id,
        'assigned_to' => $assignee->id,
        'title' => 'Wrong priority',
        'description' => null,
        'status' => 'todo',
        'priority' => 'low',
    ]);

    Sanctum::actingAs($assignee);

    $response = $this->get(
        "/api/v1/stores/{$store->id}/tasks/export?status=todo&priority=high"
    );

    $response->assertOk();

    $csv = str_replace("\xEF\xBB\xBF", '', $response->streamedContent());
    $lines = preg_split('/\r\n|\n|\r/', trim($csv));

    expect($lines)->toHaveCount(2);
    expect($csv)->toContain('Visible assigned task');
    expect($csv)->not->toContain('Invisible unassigned task');
    expect($csv)->not->toContain('Wrong priority');
});

it('does not export tasks from a store where the user is not a member', function () {
    [$manager, $assignee, $store] = createStoreExportContextForA20();

    $otherStore = Store::factory()->create();

    Task::forceCreate([
        'store_id' => $store->id,
        'created_by' => $manager->id,
        'assigned_to' => $assignee->id,
        'title' => 'Current store task',
        'description' => null,
        'status' => 'todo',
        'priority' => 'medium',
    ]);

    Sanctum::actingAs($manager);

    $this->get("/api/v1/stores/{$otherStore->id}/tasks/export")
        ->assertnotfound();
});
