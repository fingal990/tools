<?php

namespace App\Filament\Pages;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Support\StoreSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * @property-read Schema $form
 */
class StoreSettingsPage extends Page
{
    protected static ?string $title = 'Store settings';

    protected static ?string $slug = 'store-settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.store-settings';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $admin = auth('admin')->user();

        return $admin instanceof Admin && $admin->hasPermission(AdminPermission::ManageSettings);
    }

    public function mount(): void
    {
        $this->form->fill(app(StoreSettings::class)->all());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([
                    Section::make('Store')
                        ->columns(2)
                        ->schema([
                            TextInput::make('store_name')
                                ->maxLength(100)
                                ->placeholder(config('app.name'))
                                ->helperText('Shown in the storefront header, page titles and emails.'),
                            TextInput::make('contact_email')
                                ->email()
                                ->maxLength(255)
                                ->helperText('Shown in the storefront footer.'),
                            TextInput::make('phone')
                                ->tel()
                                ->maxLength(32),
                            Textarea::make('address')
                                ->rows(3)
                                ->maxLength(500),
                        ]),
                    Section::make('Orders & stock')
                        ->columns(2)
                        ->schema([
                            TextInput::make('order_notification_email')
                                ->label('New order notifications')
                                ->email()
                                ->maxLength(255)
                                ->helperText('Gets an email for every paid order. Leave empty to turn it off.'),
                            TextInput::make('low_stock_threshold')
                                ->integer()
                                ->minValue(0)
                                ->required()
                                ->helperText('Products at or below this stock appear in the dashboard\'s low stock list.'),
                        ]),
                ])
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')->submit('save'),
                        ]),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        app(StoreSettings::class)->save($this->form->getState());

        Notification::make()->title('Settings saved.')->success()->send();
    }
}
