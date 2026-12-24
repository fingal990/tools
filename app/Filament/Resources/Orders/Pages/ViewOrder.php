<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Admin;
use App\Models\Order;
use App\Services\OrderService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use InvalidArgumentException;

/**
 * @property Order $record
 */
class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('ship')
                ->label('Mark as shipped')
                ->icon(Heroicon::OutlinedTruck)
                ->visible(fn (Order $record) => $record->status->canChangeTo(OrderStatus::Shipped) && $this->allowed('fulfill'))
                ->modalDescription('The customer gets an email with the tracking details.')
                ->schema([
                    TextInput::make('tracking_number')->maxLength(255),
                    TextInput::make('tracking_url')->label('Tracking link')->url()->maxLength(500),
                ])
                ->action($this->run(fn (OrderService $orders, Order $order, array $data, ?Admin $admin) => $orders->ship(
                    $order,
                    $data['tracking_number'] ?: null,
                    $data['tracking_url'] ?: null,
                    $admin,
                ), 'Order marked as shipped.')),

            Action::make('complete')
                ->label('Mark as completed')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn (Order $record) => $record->status->canChangeTo(OrderStatus::Completed) && $this->allowed('fulfill'))
                ->requiresConfirmation()
                ->action($this->run(fn (OrderService $orders, Order $order, array $data, ?Admin $admin) => $orders->complete($order, $admin), 'Order completed.')),

            Action::make('refund')
                ->label('Record refund')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->visible(fn (Order $record) => $record->status->canChangeTo(OrderStatus::Refunded) && $this->allowed('manage'))
                ->modalDescription('Refund the customer in Stripe or PayPal first, then record it here. Stock is not returned automatically.')
                ->schema([Textarea::make('note')->rows(2)->maxLength(1000)])
                ->action($this->run(fn (OrderService $orders, Order $order, array $data, ?Admin $admin) => $orders->refund($order, $data['note'] ?? null, $admin), 'Refund recorded.')),

            Action::make('cancel')
                ->label('Cancel order')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->visible(fn (Order $record) => $record->status->canChangeTo(OrderStatus::Canceled) && $this->allowed('manage'))
                ->requiresConfirmation()
                ->modalDescription(fn (Order $record) => $record->status === OrderStatus::Paid
                    ? 'The items go back in stock. This order is paid: refund the customer in '.OrderService::gatewayName($record->payment_method).' as well.'
                    : 'The items go back in stock.')
                ->schema([Textarea::make('note')->rows(2)->maxLength(1000)])
                ->action($this->run(fn (OrderService $orders, Order $order, array $data, ?Admin $admin) => $orders->cancel($order, $data['note'] ?? null, $admin), 'Order canceled.')),
        ];
    }

    private function allowed(string $ability): bool
    {
        return auth('admin')->user()?->can($ability, $this->record) ?? false;
    }

    /**
     * Wraps a status change: runs it, reloads the order and shows the result.
     *
     * @param  Closure(OrderService, Order, array<string, mixed>, ?Admin): void  $change
     */
    private function run(Closure $change, string $successMessage): Closure
    {
        return function (array $data) use ($change, $successMessage): void {
            $admin = auth('admin')->user();

            try {
                $change(app(OrderService::class), $this->record, $data, $admin instanceof Admin ? $admin : null);
            } catch (InvalidArgumentException) {
                Notification::make()->title('The order status has changed in the meantime. Please reload the page.')->danger()->send();

                return;
            }

            $this->record->refresh();

            Notification::make()->title($successMessage)->success()->send();
        };
    }
}
