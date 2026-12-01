<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
        throw new RuntimeException('Workspace tests require isolated in-memory SQLite.');
    }
    foreach (glob(database_path('migrations/*.php')) as $migration) {
        (require $migration)->up();
    }
    DB::table('branch_tb')->insert(['ID' => 1, 'branch_name' => 'Test', 'branch_code' => 'TEST']);
    DB::table('roles_tb')->insert([
        ['ID' => 1, 'role_name' => 'Admin', 'branch_id' => 1],
        ['ID' => 2, 'role_name' => 'Staff', 'branch_id' => 1],
    ]);
    foreach ([1 => 'super_admin', 2 => 'admin', 3 => 'user', 4 => 'user', 5 => 'user'] as $id => $type) {
        DB::table('users_tb')->insert([
            'ID' => $id, 'username' => 'Contact '.$id, 'email' => "contact$id@example.test", 'password' => 'unused',
            'role_id' => $id < 3 ? 1 : 2, 'user_type' => $type, 'status' => $id !== 5,
            'managed_by_user_id' => $id === 3 || $id === 5 ? 2 : null,
        ]);
    }
    DB::table('authorization_state_tb')->where('ID', 1)->update(['enabled' => true]);
});

it('permits reciprocal direct messaging within account scope and isolates conversation history', function () {
    $this->getJson('/api/workspace/conversations')->assertUnauthorized();
    Sanctum::actingAs(User::findOrFail(2));
    $this->getJson('/api/workspace/contacts')->assertOk()->assertJsonPath('data.0.id', 1)->assertJsonPath('data.1.id', 3)->assertJsonCount(2, 'data');
    $this->postJson('/api/workspace/conversations', ['user_id' => 4])->assertNotFound();
    $this->postJson('/api/workspace/conversations', ['user_id' => 5])->assertNotFound();
    $id = $this->postJson('/api/workspace/conversations', ['user_id' => 3])->assertOk()->json('data.id');
    $path = "/api/workspace/conversations/$id/messages";
    $key = (string) Str::uuid();
    $this->postJson($path, ['body' => '   ', 'request_key' => $key])->assertUnprocessable();
    $this->postJson($path, ['body' => 'Hello', 'request_key' => $key, 'sender_id' => 3])->assertUnprocessable();
    $message = ['body' => '<script>plain text</script>', 'request_key' => $key];
    $cursor = $this->postJson($path, $message)->assertOk()->assertJsonPath('data.mine', true)->json('data.cursor');
    $this->postJson($path, $message)->assertOk()->assertJsonPath('data.cursor', $cursor);
    $this->getJson($path.'?after='.$cursor)->assertOk()->assertJsonCount(0, 'data');
    $this->assertDatabaseCount('message_tb', 1);
    $this->assertDatabaseCount('notifications', 1);

    Sanctum::actingAs(User::findOrFail(3));
    $this->postJson('/api/workspace/conversations', ['user_id' => 2])->assertOk()->assertJsonPath('data.id', $id);
    $this->postJson('/api/workspace/conversations', ['user_id' => 4])->assertNotFound();
    $this->getJson($path.'?after=0')->assertOk()->assertJsonPath('data.0.body', $message['body'])->assertJsonPath('data.0.mine', false);
    $this->getJson('/api/workspace/conversations')->assertOk()->assertJsonPath('data.0.unread', 1);
    $notification = $this->getJson('/api/workspace/notifications')->assertOk()->assertJsonPath('unread', 1)->json('data.0.id');

    Sanctum::actingAs(User::findOrFail(4));
    $this->getJson($path)->assertNotFound();
    $this->postJson($path, $message)->assertNotFound();
    $this->postJson("/api/workspace/conversations/$id/read", ['cursor' => $cursor])->assertNotFound();
    $this->postJson('/api/workspace/notifications/read', ['id' => $notification])->assertNotFound();
    $this->getJson('/api/workspace/notifications')->assertOk()->assertJsonPath('unread', 0);

    Sanctum::actingAs(User::findOrFail(3));
    $this->postJson("/api/workspace/conversations/$id/read", ['cursor' => $cursor])->assertOk();
    $this->getJson('/api/workspace/notifications')->assertOk()->assertJsonPath('unread', 0);
    $this->getJson('/api/workspace/conversations')->assertOk()->assertJsonPath('data.0.unread', 0);
    $this->postJson($path, ['body' => 'Reply', 'request_key' => (string) Str::uuid()])->assertOk();
    $this->getJson($path.'?before='.($cursor + 1))->assertOk()->assertJsonCount(1, 'data');
    $this->assertDatabaseCount('conversation_tb', 1);
    $headers = ['X-IntelliRide-Identifiers' => 'encrypted-v1'];
    $thread = $this->getJson('/api/workspace/conversations', $headers)->assertOk()->json('data.0.id');
    expect($thread)->toStartWith('ir1.');
    $text = '/booking-management/manage?open=123';
    $this->postJson("/api/workspace/conversations/$thread/messages", [
        'body' => $text, 'request_key' => (string) Str::uuid(),
    ], $headers)->assertOk()->assertJsonPath('data.body', $text);
    $this->getJson('/api/workspace/conversations', $headers)->assertOk()->assertJsonPath('data.0.preview', $text);

    Sanctum::actingAs(User::findOrFail(2));
    $notifications = $this->getJson('/api/workspace/notifications')->assertOk()->assertJsonPath('unread', 2)->json('data');
    $this->postJson('/api/workspace/notifications/read', ['id' => $notifications[0]['id']])->assertOk();
    $this->getJson('/api/workspace/notifications')->assertOk()->assertJsonPath('unread', 1);
    $this->postJson('/api/workspace/notifications/read', ['all' => true])->assertOk();
    $this->getJson('/api/workspace/notifications')->assertOk()->assertJsonPath('unread', 0);
    $this->getJson('/api/workspace/conversations')->assertOk()->assertJsonPath('data.0.unread', 2);
});

it('isolates preference changes and denies an inactive or password-restricted account', function () {
    Sanctum::actingAs(User::findOrFail(2));
    $this->getJson('/api/workspace/preferences')->assertOk()->assertJsonPath('data.calculator', true)->assertJsonPath('data.chatbot', false);
    $this->patchJson('/api/workspace/preferences', ['calculator' => false])->assertOk()->assertJsonPath('data.calculator', false);
    $this->patchJson('/api/workspace/preferences', ['chatbot' => true])->assertOk()->assertJsonPath('data.calculator', false)->assertJsonPath('data.chatbot', true);
    Sanctum::actingAs(User::findOrFail(3));
    $this->getJson('/api/workspace/preferences')->assertOk()->assertJsonPath('data.calculator', true)->assertJsonPath('data.chatbot', false);
    DB::table('users_tb')->where('ID', 3)->update(['must_change_password' => true]);
    $this->getJson('/api/workspace/contacts')->assertForbidden()->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
    Sanctum::actingAs(User::findOrFail(5));
    $this->getJson('/api/workspace/conversations')->assertForbidden()->assertJsonPath('code', 'ACCOUNT_INACTIVE');
});

it('uses configured legacy administrator assignments when role permissions are inactive', function () {
    DB::table('authorization_state_tb')->where('ID', 1)->update(['enabled' => false]);
    config(['access.administration_users' => ['2'], 'access.administrator_roles' => ['ADMIN']]);
    Sanctum::actingAs(User::findOrFail(3));
    $this->getJson('/api/workspace/contacts')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 2);
    $this->postJson('/api/workspace/conversations', ['user_id' => 1])->assertNotFound();
    $this->postJson('/api/workspace/conversations', ['user_id' => 2])->assertOk();
});
