<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\RelationManagers\OrdersRelationManager;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Address;
use App\Models\Admin;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesOrders;
use Tests\TestCase;

class CustomerAdminTest extends TestCase
{
    use CreatesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->actingAs(Admin::factory()->create(), 'admin');
    }

    public function test_the_list_shows_orders_and_money_spent(): void
    {
        $customer = User::factory()->create(['name' => 'Jane Buyer']);
        $paid = $this->placeTestOrder($customer);
        app(OrderService::class)->markPaid($paid, 'fake', 'test-1', $paid->total, 'USD');
        $this->placeTestOrder($customer);

        Livewire::test(ListCustomers::class)
            ->assertCanSeeTableRecords([$customer])
            ->assertSee('Jane Buyer')
            ->assertSee('$45.00')
            ->assertDontSee('$90.00');
    }

    public function test_the_customer_page_shows_addresses_and_orders(): void
    {
        $customer = User::factory()->create();
        Address::factory()->for($customer)->create(['line1' => '42 Harbour Rd', 'is_default' => true]);
        $order = $this->placeTestOrder($customer);

        $this->get(CustomerResource::getUrl('view', ['record' => $customer]))
            ->assertOk()
            ->assertSee($customer->email)
            ->assertSee('42 Harbour Rd')
            ->assertSee('Default address');

        Livewire::test(OrdersRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->assertCanSeeTableRecords([$order]);
    }

    public function test_orders_link_to_their_customer(): void
    {
        $customer = User::factory()->create();
        $order = $this->placeTestOrder($customer);

        $this->get(OrderResource::getUrl('view', ['record' => $order]))
            ->assertOk()
            ->assertSee(CustomerResource::getUrl('view', ['record' => $customer]), false);
    }

    public function test_admins_can_send_a_password_reset_email(): void
    {
        Notification::fake();
        $customer = User::factory()->create();

        Livewire::test(ViewCustomer::class, ['record' => $customer->id])
            ->callAction('sendPasswordReset')
            ->assertHasNoActionErrors();

        Notification::assertSentTo($customer, ResetPassword::class);
    }
}
