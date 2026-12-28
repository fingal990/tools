<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminPermission;
use App\Support\Currencies;
use App\Support\StoreSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StoreSettingsController extends AdminController
{
    public function edit(StoreSettings $settings): View
    {
        $this->authorizeSettings(AdminPermission::SettingsView);

        $values = $settings->all();
        $values['display_currencies'] = array_values(array_filter(explode(',', (string) $values['display_currencies'])));

        return view('admin.settings.edit', [
            'settings' => $values,
            'readonly' => ! $this->admin()->hasPermission(AdminPermission::SettingsUpdate),
        ]);
    }

    public function update(Request $request, StoreSettings $settings): RedirectResponse
    {
        $this->authorizeSettings(AdminPermission::SettingsUpdate);

        $data = $request->validate([
            'store_name' => ['nullable', 'string', 'max:100'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:500'],
            'ga4_measurement_id' => ['nullable', 'regex:/^G-[A-Z0-9]{4,20}$/'],
            'order_notification_email' => ['nullable', 'email', 'max:255'],
            'display_currencies' => ['array'],
            'display_currencies.*' => [Rule::in(array_keys(Currencies::SUPPORTED))],
            'low_stock_threshold' => ['required', 'integer', 'min:0', 'max:100000'],
        ], [
            'ga4_measurement_id.regex' => '请填写 Google Analytics → 管理 → 数据流 中的衡量 ID，例如 G-ABC123XYZ。',
        ], [
            'store_name' => '店铺名称',
            'contact_email' => '联系邮箱',
            'phone' => '联系电话',
            'address' => '地址',
            'ga4_measurement_id' => 'GA4 衡量 ID',
            'order_notification_email' => '新订单通知邮箱',
            'low_stock_threshold' => '低库存预警阈值',
        ]);

        $data['display_currencies'] = implode(',', array_values(array_unique($data['display_currencies'] ?? [])));
        $settings->save($data);

        return redirect()->route('admin.settings.edit')->with('success', '店铺设置已保存。');
    }

    private function authorizeSettings(AdminPermission $permission): void
    {
        abort_unless($this->admin()->hasPermission($permission), 403);
    }
}
