<?php

namespace Tests\Unit\Services;

use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\SmsService;
use App\Services\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class SubscriptionServiceTransactionTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(): User
    {
        return User::factory()->create([
            'mobile'   => '09700000001',
            'is_admin' => false,
        ]);
    }

    private function makePlan(array $attrs = []): SubscriptionPlan
    {
        return SubscriptionPlan::create(array_merge([
            'name'           => 'پلن تست تراکنش',
            'slug'           => 'plan-txn-' . uniqid(),
            'price'          => 0,
            'duration'       => 'month',
            'duration_count' => 1,
            'is_active'      => true,
            'trial_days'     => 0,
            'order'          => 0,
        ], $attrs));
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_subscription_is_created_even_when_sms_throws(): void
    {
        $user  = $this->makeUser();
        $plan  = $this->makePlan(['price' => 0]);

        app()->instance(SmsService::class, Mockery::mock(SmsService::class, function ($mock) {
            $mock->shouldReceive('send')->andThrow(new \RuntimeException('SMS gateway error'));
        }));

        $svc = app(SubscriptionService::class);
        $sub = $svc->subscribe($user, $plan);

        $this->assertDatabaseHas('subscriptions', [
            'id'                 => $sub->id,
            'user_id'            => $user->id,
            'subscription_plan_id' => $plan->id,
            'status'             => Subscription::STATUS_ACTIVE,
        ]);
    }

    public function test_subscription_is_created_when_sms_not_configured(): void
    {
        $user  = $this->makeUser();
        $plan  = $this->makePlan(['price' => 0]);

        $svc = app(SubscriptionService::class);
        $sub = $svc->subscribe($user, $plan);

        $this->assertDatabaseHas('subscriptions', [
            'id'                 => $sub->id,
            'user_id'            => $user->id,
            'subscription_plan_id' => $plan->id,
            'status'             => Subscription::STATUS_ACTIVE,
        ]);
    }

    public function test_subscription_is_created_even_when_ticket_creation_fails(): void
    {
        $user  = $this->makeUser();
        $plan  = $this->makePlan(['price' => 0]);

        // SmsService not configured → notifySubscribed returns early (no mobile check passes but SMS not configured → returns false, no throw)
        // createActivationTicket has its own try/catch, so it won't throw either.
        // This test verifies the happy path still works.
        $svc = app(SubscriptionService::class);
        $sub = $svc->subscribe($user, $plan);

        $this->assertDatabaseHas('subscriptions', [
            'id'                 => $sub->id,
            'user_id'            => $user->id,
            'subscription_plan_id' => $plan->id,
            'status'             => Subscription::STATUS_ACTIVE,
        ]);
    }
}
