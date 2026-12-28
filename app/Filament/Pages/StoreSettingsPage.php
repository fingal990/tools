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
    protected static ?string $title = '店铺设置';

    protected static ?string $navigationLabel = '店铺设置';

    protected static ?string $slug = 'store-settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = '系统设置';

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
                    Section::make('店铺基础资料')
                        ->columns(2)
                        ->schema([
                            TextInput::make('store_name')
                                ->label('店铺名称')
                                ->maxLength(100)
                                ->placeholder(config('app.name'))
                                ->helperText('显示在前台顶部导航、页面标题及系统邮件中。'),
                            TextInput::make('contact_email')
                                ->label('联系邮箱')
                                ->email()
                                ->maxLength(255)
                                ->helperText('显示在前台页脚。'),
                            TextInput::make('phone')
                                ->label('联系电话')
                                ->tel()
                                ->maxLength(32),
                            Textarea::make('address')
                                ->label('公司/发货地址')
                                ->rows(3)
                                ->maxLength(500),
                        ]),
                    Section::make('统计与分析')
                        ->schema([
                            TextInput::make('ga4_measurement_id')
                                ->label('Google Analytics 4 衡量 ID')
                                ->placeholder('G-XXXXXXXXXX')
                                ->regex('/^G-[A-Z0-9]{4,20}$/')
                                ->validationMessages(['regex' => '请填写 Google Analytics → 管理 → 数据流 中的衡量 ID，例如 G-ABC123XYZ。'])
                                ->helperText('访客需先同意 Cookie 授权后才会加载 GA4；启用前请在隐私政策中说明。'),
                        ]),
                    Section::make('订单与库存设置')
                        ->columns(2)
                        ->schema([
                            TextInput::make('order_notification_email')
                                ->label('新订单通知邮箱')
                                ->email()
                                ->maxLength(255)
                                ->helperText('每笔已付款订单都会发送提醒到此邮箱，留空则关闭通知。'),
                            CheckboxList::make('display_currencies')
                                ->label('参考展示币种')
                                ->options(Currencies::SUPPORTED)
                                ->columns(3)
                                ->helperText('客户可切换以下币种查看参考价格；实际结算仍以 '.config('shop.currency').' 计价，汇率每日自动更新。')
                                ->columnSpanFull(),
                            TextInput::make('low_stock_threshold')
                                ->label('低库存预警阈值')
                                ->integer()
                                ->minValue(0)
                                ->required()
                                ->helperText('库存低于或等于此数值的商品将出现在控制台低库存预警列表。'),
                        ]),
                ])
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')->label('保存全部设置')->submit('save'),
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

        Notification::make()->title('店铺设置已保存。')->success()->send();
    }
}
