<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;

class AccountAndOrderApiTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)), 'jwt.secret' => str_repeat('b', 64)]);
        DB::purge();
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('email')->unique(); $t->string('password_hash');
            $t->string('first_name')->nullable(); $t->string('last_name')->nullable();
            $t->string('phone')->nullable(); $t->boolean('is_Admin')->default(false);
            $t->text('totp_secret')->nullable(); $t->timestamp('totp_enabled_at')->nullable();
        });
        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary(); $t->string('token'); $t->timestamp('created_at')->nullable();
        });
        Schema::create('bans', function (Blueprint $t) { $t->id(); $t->integer('id_users'); $t->timestamp('end_time')->nullable(); });
        Schema::create('shipping_methods', function (Blueprint $t) { $t->id(); $t->string('name'); $t->decimal('price'); });
        Schema::create('products', function (Blueprint $t) {
            $t->id(); $t->decimal('base_price'); $t->decimal('promo_price')->nullable();
            $t->string('name')->nullable(); $t->string('image_url')->nullable();
            $t->integer('stock_quantity'); $t->boolean('isarchival')->default(false);
        });
        Schema::create('orders', function (Blueprint $t) {
            $t->id(); $t->integer('user_id'); $t->integer('shipping_method_id'); $t->string('tracking_status');
            $t->decimal('shipping_cost'); $t->string('shipping_first_name'); $t->string('shipping_last_name');
            $t->string('shipping_phone'); $t->string('shipping_street')->nullable(); $t->string('shipping_postal_code')->nullable();
            $t->string('shipping_city')->nullable(); $t->string('payment_method'); $t->string('pickup_point_info')->nullable(); $t->timestamp('created_at');
        });
        Schema::create('order_items', function (Blueprint $t) { $t->id(); $t->integer('order_id'); $t->integer('product_id'); $t->integer('quantity'); $t->decimal('unit_price'); });
        Schema::create('cart_items', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->integer('product_id'); $t->integer('quantity'); });
        Schema::create('reviews', function (Blueprint $t) { $t->id(); $t->integer('product_id'); $t->integer('user_id'); $t->string('moderation_status'); });
        Schema::create('moderation_audits', function (Blueprint $t) { $t->id(); $t->integer('review_id'); $t->text('comment_snapshot')->nullable(); });
    }

    public function test_api_guest_is_unauthorized_without_a_json_accept_header(): void
    {
        $this->get('/api/cart')->assertUnauthorized()->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_only_owner_can_delete_rejected_review(): void
    {
        $owner = User::create(['email' => 'owner@example.com', 'password_hash' => Hash::make('Password123')]);
        $other = User::create(['email' => 'other@example.com', 'password_hash' => Hash::make('Password123')]);
        DB::table('products')->insert(['id' => 1, 'base_price' => 100, 'stock_quantity' => 1, 'isarchival' => false]);
        DB::table('reviews')->insert(['id' => 1, 'product_id' => 1, 'user_id' => $owner->id, 'moderation_status' => 'rejected']);
        DB::table('moderation_audits')->insert(['review_id' => 1, 'comment_snapshot' => 'Komentarz']);
        $otherToken = $this->postJson('/api/login', ['email' => $other->email, 'password' => 'Password123'])->assertOk()->json('access_token');
        app('tymon.jwt')->unsetToken();
        app('auth')->forgetGuards();
        $ownerToken = $this->postJson('/api/login', ['email' => $owner->email, 'password' => 'Password123'])->assertOk()->json('access_token');
        // Each real HTTP request starts with a fresh guard; feature tests reuse the application.
        app('tymon.jwt')->unsetToken(); app('auth')->forgetGuards();
        $this->deleteJson('/api/products/1/comments/1', [], ['Authorization' => 'Bearer '.$otherToken])->assertForbidden();
        app('tymon.jwt')->unsetToken(); app('auth')->forgetGuards();
        $this->deleteJson('/api/products/1/comments/1', [], ['Authorization' => 'Bearer '.$ownerToken])->assertNoContent();
        $this->assertDatabaseMissing('reviews', ['id' => 1]);
        $this->assertDatabaseHas('moderation_audits', ['review_id' => 1, 'comment_snapshot' => null]);
    }

    public function test_registration_and_password_reset(): void
    {
        Notification::fake();
        $this->postJson('/api/register', ['first_name' => 'Jan', 'last_name' => 'Kowalski', 'email' => 'JAN@example.com',
            'password' => 'Password123', 'password_confirmation' => 'Password123'])->assertCreated();
        $user = User::where('email', 'jan@example.com')->firstOrFail();
        $this->postJson('/api/password/forgot', ['email' => $user->email])->assertOk();
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $this->postJson('/api/password/reset', ['email' => $user->email, 'token' => $notification->token,
                'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'])->assertOk();
            return true;
        });
        $this->assertTrue(Hash::check('NewPassword123', $user->fresh()->password_hash));
    }

    public function test_totp_setup_and_order_stock_are_enforced(): void
    {
        $user = User::create(['email' => 'jan@example.com', 'first_name' => 'Jan', 'last_name' => 'Kowalski',
            'password_hash' => Hash::make('Password123'), 'is_Admin' => false]);
        $token = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Password123'])->assertOk()->json('access_token');
        $headers = ['Authorization' => 'Bearer '.$token];
        $secret = $this->postJson('/api/totp/setup', ['current_password' => 'Password123'], $headers)->assertOk()->json('data.secret');
        $code = (new \PragmaRX\Google2FA\Google2FA())->getCurrentOtp($secret);
        $this->assertNull($user->fresh()->totp_secret);
        $wrongCode = $code === '000000' ? '999999' : '000000';
        $this->postJson('/api/totp/confirm', ['code' => $wrongCode], $headers)->assertUnprocessable();
        $this->assertNull($user->fresh()->totp_enabled_at);
        $this->postJson('/api/totp/confirm', ['code' => $code], $headers)->assertOk();
        $this->getJson('/api/me', $headers)->assertUnauthorized();
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnauthorized();
        $challenge = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Password123'])
            ->assertOk()->assertJsonPath('requires_totp', true)->assertJsonMissingPath('access_token')->json('challenge');
        $this->postJson('/api/login/totp', ['challenge' => $challenge, 'code' => $wrongCode])->assertUnauthorized();
        $token = $this->postJson('/api/login/totp', ['challenge' => $challenge, 'code' => $code])->assertOk()->json('access_token');
        $this->postJson('/api/login/totp', ['challenge' => $challenge, 'code' => $code])->assertUnauthorized();
        $headers = ['Authorization' => 'Bearer '.$token];
        DB::table('shipping_methods')->insert(['id' => 1, 'name' => 'Odbiór osobisty', 'price' => 0]);
        DB::table('products')->insert(['id' => 1, 'base_price' => 100, 'promo_price' => 80, 'stock_quantity' => 3, 'isarchival' => false]);
        DB::table('cart_items')->insert(['user_id' => $user->id, 'product_id' => 1, 'quantity' => 3]);
        $order = ['recipient_first_name' => 'Jan', 'recipient_last_name' => 'Kowalski', 'recipient_phone' => '123456789',
            'shipping_method_id' => 1, 'payment_method' => 'blik', 'terms_accepted' => true, 'items' => [['product_id' => 1, 'quantity' => 2]]];
        $created = $this->postJson('/api/orders', $order, $headers)->assertCreated()
            ->assertJsonPath('data.items_total', 160)->assertJsonPath('data.total', 160);
        $this->getJson('/api/orders/'.$created->json('data.id'), $headers)->assertOk()
            ->assertJsonPath('data.total', 160);
        $this->assertEquals(1, DB::table('products')->value('stock_quantity'));
        $this->assertEquals(1, DB::table('cart_items')->value('quantity'));
        $this->assertEquals(80, DB::table('order_items')->value('unit_price'));
        $this->postJson('/api/orders', $order, $headers)->assertUnprocessable();
        $this->assertEquals(1, DB::table('orders')->count());
    }
}
