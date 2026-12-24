<?php

namespace App\Filament\Pages;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Support\Currencies;
use App\Support\StoreSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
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
        $settings = app(StoreSettings::class)->all();
        $settings['display_currencies'] = array_values(array_filter(explode(',', (string) $settings['display_currencies'])));

        $this->form->fill($settings);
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
                    Section::make('Analytics')
                        ->schema([
                            TextInput::make('ga4_measurement_id')
                                ->label('Google Analytics 4 measurement ID')
                                ->placeholder('G-XXXXXXXXXX')
                                ->regex('/^G-[A-Z0-9]{4,20}$/')
                                ->validationMessages(['regex' => 'Use the ID from Google Analytics → Admin → Data streams, e.g. G-ABC123XYZ.'])
                                ->helperText('Visitors are asked for consent first; Google Analytics only loads after they accept. Update your Privacy Policy to mention Google Analytics before turning this on.'),
                        ]),
                    Section::make('Orders & stock')
                        ->columns(2)
                        ->schema([
                            TextInput::make('order_notification_email')
                                ->label('New order notifications')
                                ->email()
                                ->maxLength(255)
                                ->helperText('Gets an email for every paid order. Leave empty to turn it off.'),
                            CheckboxList::make('display_currencies')
                                ->label('Reference currencies')
                                ->options(Currencies::SUPPORTED)
                                ->columns(3)
                                ->helperText('Customers can show approximate prices in these currencies. Payment is always in '.config('shop.currency').'. Rates update daily.')
                                ->columnSpanFull(),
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

        $state = $this->form->getState();
        $state['display_currencies'] = implode(',', $state['display_currencies'] ?? []);

        app(StoreSettings::class)->save($state);

        Notification::make()->title('Settings saved.')->success()->send();
    }
}
